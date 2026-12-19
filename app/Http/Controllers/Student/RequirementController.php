<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Student\Concerns\HandlesOfflineSubmissions;


class RequirementController extends Controller
{
        use HandlesOfflineSubmissions;
    private const STAGES = ['Field Study', 'Internship'];

    /** PDF, images, Word and Excel. */
    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'];

    /** Weeks listed per level. Shared with the coordinator's week picker. */
    private const MAX_WEEKS = RequirementSchedule::MAX_WEEKS;

    private const INTERNSHIP_LOCKED_MESSAGE = 'Internship is not open for your account. Ask your coordinator.';

    /*
    |--------------------------------------------------------------------------
    | Small helpers
    |--------------------------------------------------------------------------
    */

    private function resolveStage(Request $request): string
    {
        $stage = $request->route('stage') ?? 'Field Study';

        return in_array($stage, self::STAGES, true) ? $stage : 'Field Study';
    }

    private function currentStudent(): Student
    {
        $student = Student::where('user_id', Auth::id())->first();

        abort_unless($student !== null, 403, 'No student profile found for this account.');

        return $student;
    }

    private function routeFor(string $stage): string
    {
        return $stage === 'Internship'
            ? 'student.internship.requirements'
            : 'student.field-study.requirements';
    }

    private function isAcceptedFor(Student $student, string $stage): bool
    {
        return $stage === 'Internship'
            ? $student->internship_status === 'accepted'
            : $student->field_study_status === 'accepted';
    }

    private function stageClosed(Student $student, string $stage): bool
    {
        return $stage === 'Internship'
            ? $student->internship_completed_at !== null
            : $student->field_study_completed_at !== null;
    }

    /** Latest non-cancelled deployment of this stage. */
    private function stageDeployment(Student $student, string $stage): ?Deployment
    {
        return $student->deployments()
            ->where('program', $stage)
            ->where('status', '!=', 'cancelled')
            ->latest('id')
            ->first();
    }

    private function isDeployed(?Deployment $deployment): bool
    {
        return $deployment !== null
            && $deployment->is_approved
            && $deployment->deployment_date !== null;
    }

    /** The batch's school year: the one on the deployment, else the current one. */
    private function schoolYearFor(?Deployment $deployment): string
    {
        return $deployment?->school_year ?: StagePeriod::currentSchoolYear();
    }

    /** Was this slot's file sent back by the coordinator? Then a late resubmit is allowed. */
    private function wasSentBack(Student $student, RequirementDefinition $definition, int $week, string $day): bool
    {
        return Requirement::where([
            'student_id'                => $student->id,
            'requirement_definition_id' => $definition->id,
            'week_number'               => $week,
            'day_of_week'               => $day,
        ])->where('status', Requirement::STATUS_REJECTED)->exists();
    }

    private function resolveMode(Student $student, string $stage, ?Deployment $deployment): string
    {
        if ($this->stageClosed($student, $stage)) {
            return 'completed';
        }

        if (! $this->isAcceptedFor($student, $stage)) {
            return 'initial';
        }

        if (! $deployment) {
            return 'select_school';
        }

        return $this->isDeployed($deployment) ? 'ongoing' : 'awaiting_deployment';
    }

    /**
     * Field Study tabs. state: current (open) | done (closed) | locked (not started or not set).
     * `open` means the tab can be clicked.
     */
    private function buildLevels($periods): array
    {
        $levels = [];

        foreach ([1 => StagePeriod::FIELD_STUDY_1, 2 => StagePeriod::FIELD_STUDY_2] as $number => $key) {
            $period = $periods->get($key);
            $state  = $period->state();

            $levels[$number] = [
                'label'   => $period->label(),
                'state'   => match ($state) {
                    'open', 'reopened' => 'current',
                    'closed'           => 'done',
                    default            => 'locked',
                },
                'open'    => in_array($state, ['open', 'reopened', 'closed'], true),
                'period'  => $period,
                'message' => $period->submissionBlockReason(),
            ];
        }

        return $levels;
    }

    /** The requested level if its tab is open, otherwise the latest open one. */
    private function resolveLevel(array $levels, Request $request): int
    {
        $open      = collect($levels)->filter(fn ($l) => $l['open'])->keys();
        $requested = (int) $request->query('level', 0);

        return $open->contains($requested) ? $requested : ($open->last() ?? 1);
    }

    /** completed = approved, waiting = pending/resubmitted, rejected = sent back. */
    private function counts($definitions, $submissions, int $week, string $day): array
    {
        $counts = ['total' => $definitions->count(), 'completed' => 0, 'waiting' => 0, 'rejected' => 0];

        foreach ($definitions as $definition) {
            $status = $submissions->get("{$definition->id}|{$week}|{$day}")?->status;

            if ($status === Requirement::STATUS_APPROVED) {
                $counts['completed']++;
            } elseif (in_array($status, Requirement::NEEDS_REVIEW, true)) {
                $counts['waiting']++;
            } elseif ($status === Requirement::STATUS_REJECTED) {
                $counts['rejected']++;
            }
        }

        return $counts;
    }

    private function sumCounts(array ...$sets): array
    {
        $sum = ['total' => 0, 'completed' => 0, 'waiting' => 0, 'rejected' => 0];

        foreach ($sets as $set) {
            foreach ($sum as $key => $value) {
                $sum[$key] += $set[$key];
            }
        }

        return $sum;
    }

    /**
     * Weeks -> whole-week requirements + days -> requirements for the view.
     * Only days inside the period appear, and only when something is scheduled for them.
     * per_week requirements sit in 'whole' (stored with day "any").
     *
     * `submittable` = a student may upload right now (today's day / this week, or reopened).
     * Rejected files are handled per row in the view, so they can still be resubmitted.
     */
    private function buildWeeks(StagePeriod $period, $definitions, $submissions): array
    {
        $today = Carbon::today();
        $weeks = [];
        $any   = RequirementSchedule::ANY_DAY;

        if (! $period->isConfigured()) {
            return $weeks;
        }

        for ($n = 1; $n <= self::MAX_WEEKS; $n++) {
            $days = [];

            foreach (Deployment::DAYS as $day) {
                $date = $period->slotDate($n, $day);

                if (! $date || ! $period->containsDate($date)) {
                    continue;
                }

                $dayDefinitions = $definitions
                    ->filter(fn ($d) => $d->isScheduledFor($n, $day))
                    ->values();

                if ($dayDefinitions->isEmpty()) {
                    continue;
                }

                $days[] = [
                    'key'         => $day,
                    'label'       => ucfirst($day),
                    'date'        => $date,
                    'unlocked'    => $date->lte($today),
                    'submittable' => $period->daySubmissionReason($date) === null,
                    'definitions' => $dayDefinitions,
                    'counts'      => $this->counts($dayDefinitions, $submissions, $n, $day),
                ];
            }

            $whole = null;

            if ($period->containsWeek($n)) {
                $wholeDefinitions = $definitions
                    ->filter(fn ($d) => $d->isScheduledFor($n, $any))
                    ->values();

                if ($wholeDefinitions->isNotEmpty()) {
                    $whole = [
                        'definitions' => $wholeDefinitions,
                        'submittable' => $period->weekSubmissionReason($n) === null,
                        'counts'      => $this->counts($wholeDefinitions, $submissions, $n, $any),
                    ];
                }
            }

            if (empty($days) && $whole === null) {
                continue;
            }

            $weekStart = $period->weekStart($n);

            $weeks[] = [
                'number'   => $n,
                'start'    => $weekStart,
                'end'      => $weekStart->copy()->addDays(6),
                'unlocked' => $weekStart->lte($today),
                'whole'    => $whole,
                'days'     => $days,
                'counts'   => $this->sumCounts(
                    ...array_merge(
                        array_column($days, 'counts'),
                        $whole ? [$whole['counts']] : []
                    )
                ),
            ];
        }

        return $weeks;
    }

    private function submissionBlockReason(
        Student $student,
        RequirementDefinition $definition,
        ?int $week,
        ?string $day
    ): ?string {
        $stage = $definition->stage;
        $phase = $definition->phase ?? 'initial';

        // Someone else's extra, or a requirement for the other sex.
        if (! $definition->appliesToStudent($student)) {
            return 'This requirement is not assigned to you.';
        }

        if ($stage === 'Internship' && ! $student->is_internship_unlocked) {
            return self::INTERNSHIP_LOCKED_MESSAGE;
        }

        if ($this->stageClosed($student, $stage)) {
            return $stage === 'Internship'
                ? 'Your Internship is already completed.'
                : 'Your Field Study is already completed.';
        }

        if ($phase === 'terminal') {
            $deployment = $this->stageDeployment($student, $stage);

            if (! $this->isAcceptedFor($student, $stage) || ! $this->isDeployed($deployment)) {
                return 'You can submit terminal requirements after your deployment is approved.';
            }

            return $definition->terminalBlockReason();
        }

        if ($phase !== 'ongoing') {
            return null;
        }

        // ── Ongoing rules ──
        $deployment = $this->stageDeployment($student, $stage);

        if (! $this->isAcceptedFor($student, $stage) || ! $this->isDeployed($deployment)) {
            return 'You can submit ongoing requirements after your deployment is approved.';
        }

        $period = StagePeriod::resolve(
            $this->schoolYearFor($deployment),
            StagePeriod::keyFor($stage, $definition->level)
        );

        if ($reason = $period->submissionBlockReason()) {
            return $reason;
        }

        if ($week === null || $day === null) {
            return 'Please choose the week and the day for this requirement.';
        }

        // ── Whole-week requirement: one file per week, day is always "any" ──
        if ($definition->is_per_week) {
            if ($day !== RequirementSchedule::ANY_DAY) {
                return 'This requirement is submitted once per week, not per day.';
            }

            if (! $definition->isScheduledFor($week, RequirementSchedule::ANY_DAY)) {
                return 'This requirement is not scheduled for that week.';
            }

            return $period->weekSubmissionReason(
                $week,
                $this->wasSentBack($student, $definition, $week, $day)
            );
        }

        // ── Per-day requirement ──
        if ($day === RequirementSchedule::ANY_DAY) {
            return 'This requirement must be submitted for a specific day.';
        }

        if (! $definition->isScheduledFor($week, $day)) {
            return 'This requirement is not scheduled for that week and day.';
        }

        return $period->daySubmissionReason(
            $period->slotDate($week, $day),
            $this->wasSentBack($student, $definition, $week, $day)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Page
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $student = $this->currentStudent();

        $requestedStage = $this->resolveStage($request);

        if ($requestedStage === 'Internship' && ! $student->is_internship_unlocked) {
            return redirect()
                ->route('student.field-study.requirements')
                ->with('error', self::INTERNSHIP_LOCKED_MESSAGE);
        }

        // One page, two URLs: always land on the stage the student is in.
        $stage = $student->active_stage;

        if ($requestedStage !== $stage) {
            return redirect()->route($this->routeFor($stage));
        }

        $deployment = $this->stageDeployment($student, $stage);
        $mode       = $this->resolveMode($student, $stage, $deployment);

        $periods = StagePeriod::allFor($this->schoolYearFor($deployment));

        // Field Study: FS1 / FS2 tabs, driven by the coordinator's dates.
        $level  = null;
        $levels = [];

        if ($stage === 'Field Study') {
            $levels = $this->buildLevels($periods);
            $level  = $this->resolveLevel($levels, $request);
            $period = $periods->get(StagePeriod::keyFor('Field Study', $level));
        } else {
            $period = $periods->get(StagePeriod::INTERNSHIP);
        }

        // ── Definitions ──
        $definitions = collect();

        // Initial requirements stay visible after acceptance. A requirement added later
        // (e.g. to a deployed student) must still be submittable.
        $initialDefinitions = collect();

        if (in_array($mode, ['select_school', 'awaiting_deployment', 'ongoing'], true)) {
            $initialDefinitions = RequirementDefinition::active()
                ->forStage($stage)
                ->initial()
                ->appliesTo($student)
                ->orderByDesc('is_required')
                ->orderBy('name')
                ->get();
        }

        $terminalDefinitions = collect();

        if ($mode === 'ongoing') {
            $terminalDefinitions = RequirementDefinition::active()
                ->forStage($stage)
                ->terminal()
                ->appliesTo($student)
                ->orderByDesc('is_required')
                ->orderBy('name')
                ->get();
        }

        if ($mode === 'initial') {
            $definitions = RequirementDefinition::active()
                ->forStage($stage)
                ->initial()
                ->appliesTo($student)
                ->orderByDesc('is_required')
                ->orderBy('name')
                ->get();
        } elseif ($mode === 'ongoing') {
            $definitions = RequirementDefinition::active()
                ->forStage($stage)
                ->ongoing()
                ->appliesTo($student)
                ->with('schedules')
                ->when($stage === 'Field Study', fn ($q) => $q->forLevel($level))
                ->orderByDesc('is_required')
                ->orderBy('name')
                ->get();
        }

        // ── Submissions (this stage only) ──
        $all = Requirement::where('student_id', $student->id)
            ->whereHas('requirementDefinition', fn ($d) => $d->where('stage', $stage))
            ->orderBy('id')
            ->get();

        $submissions = $all->whereNull('week_number')->keyBy('requirement_definition_id');

        $ongoingSubmissions = $all->whereNotNull('week_number')->keyBy(
            fn ($r) => "{$r->requirement_definition_id}|{$r->week_number}|{$r->day_of_week}"
        );

        // ── Weeks (ongoing only) ──
        $weeks = [];

        if ($mode === 'ongoing' && $period->hasStarted()) {
            $weeks = $this->buildWeeks($period, $definitions, $ongoingSubmissions);
        }

        return view('student.field-study.requirements.index', [
            'student'             => $student,
            'stage'               => $stage,
            'mode'                => $mode,
            'deployment'          => $deployment,
            'level'               => $level,
            'levels'              => $levels,
            'period'              => $period,
            'periodMessage'       => $period->submissionBlockReason(),
            'periodClosed'        => $period->state() === 'closed',
            'definitions'         => $definitions,
            'initialDefinitions'  => $initialDefinitions,
            'submissions'         => $submissions,
            'ongoingSubmissions'  => $ongoingSubmissions,
            'weeks'               => $weeks,
            'openWeek'            => (int) $request->query('week', 0),
            'stageClosed'         => $this->stageClosed($student, $stage),
            'terminalDefinitions' => $terminalDefinitions,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Upload
    |--------------------------------------------------------------------------
    */

       public function store(Request $request)
    {
        $student = $this->currentStudent();
        $json    = $request->expectsJson();

        // Normal form: redirect with an error. Phone upload (JSON): a small JSON answer.
        $fail = function (string $message, ?string $route = null) use ($json) {
            if ($json) {
                return $this->offlineFail($message);
            }

            return $route
                ? redirect()->route($route)->with('error', $message)
                : back()->with('error', $message);
        };

        $validated = $request->validate([
            'requirement_definition_id' => ['required', 'exists:requirement_definitions,id'],
            'week_number'               => ['nullable', 'integer', 'between:1,' . self::MAX_WEEKS],
            'day_of_week'               => ['nullable', Rule::in([...Deployment::DAYS, RequirementSchedule::ANY_DAY])],
            'file'                      => ['required', 'file', 'mimes:' . implode(',', self::ALLOWED_EXTENSIONS), 'max:5120'],
            'client_uuid'               => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'offline_queued_at'         => ['nullable', 'date'],
        ], [
            'file.mimes' => 'Only PDF, images (JPG, PNG), Word (DOC, DOCX) and Excel (XLS, XLSX) files are allowed.',
            'file.max'   => 'The file must not be larger than 5 MB.',
        ]);

        $definition = RequirementDefinition::active()
            ->find($validated['requirement_definition_id']);

        abort_if(
            $definition === null || ! in_array($definition->stage, self::STAGES, true),
            403,
            'You are not currently allowed to submit this requirement.'
        );

        $isOngoing = ($definition->phase ?? 'initial') === 'ongoing';
        $isInitial = ! $isOngoing && ($definition->phase ?? 'initial') !== 'terminal';
        $week      = $isOngoing ? ($validated['week_number'] ?? null) : null;
        $day       = $isOngoing ? ($validated['day_of_week'] ?? null) : null;

        $routeName = $this->routeFor($definition->stage);

        $query = [];

        if ($isOngoing) {
            if ($definition->stage === 'Field Study') {
                $query['level'] = $definition->level ?? 1;
            }
            $query['week'] = $week;
        }

        // The phone retried an upload the server already saved.
        $uuid = $validated['client_uuid'] ?? null;

        if ($uuid !== null
            && Requirement::where('student_id', $student->id)->where('client_uuid', $uuid)->exists()) {
            $message = 'This file was already received.';

            return $json
                ? $this->offlineOk($message, route($routeName, $query))
                : redirect()->route($routeName, $query)->with('success', $message);
        }

        // Saved on the phone while offline: must be fresh enough (48 hours).
        [$queuedAt, $offlineError] = $this->offlineWindow($request);

        if ($offlineError !== null) {
            return $fail($offlineError, $routeName);
        }

        // For a queued file the day/week rules are judged as of the day it was queued.
        $blockReason = $this->withOfflineClock(
            $queuedAt,
            fn () => $this->submissionBlockReason($student, $definition, $week, $day)
        );

        if ($blockReason !== null) {
            $target = ($definition->stage === 'Internship' && ! $student->is_internship_unlocked)
                ? 'student.field-study'
                : $routeName;

            return $fail($blockReason, $target);
        }

        $slot = [
            'student_id'                => $student->id,
            'requirement_definition_id' => $definition->id,
            'week_number'               => $week,
            'day_of_week'               => $day,
        ];

        $existing = Requirement::where('student_id', $student->id)
            ->where('requirement_definition_id', $definition->id)
            ->when($week === null, fn ($q) => $q->whereNull('week_number'), fn ($q) => $q->where('week_number', $week))
            ->when($day === null, fn ($q) => $q->whereNull('day_of_week'), fn ($q) => $q->where('day_of_week', $day))
            ->first();

        if ($existing && $existing->is_locked) {
            return $fail('This requirement was already approved by the coordinator and can no longer be changed.');
        }

        // A file saved on the phone must never replace a newer file.
        if ($queuedAt !== null && $existing?->submitted_at !== null && $existing->submitted_at->gt($queuedAt)) {
            return $fail('A newer file was already submitted for this requirement, so the saved file was not used.');
        }

        $newStatus = match (true) {
            $existing === null
                => Requirement::STATUS_PENDING,

            in_array($existing->status, [Requirement::STATUS_REJECTED, Requirement::STATUS_RESUBMITTED], true)
                => Requirement::STATUS_RESUBMITTED,

            default
                => Requirement::STATUS_PENDING,
        };

        $file = $request->file('file');

        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $extension = $file->guessExtension() ?: 'bin';
        }

        $oldPath      = $existing?->file_path;
        $originalName = Str::limit($file->getClientOriginalName(), 250, '');
        $storedPath   = $file->storeAs(
            "requirements/{$student->id}",
            Str::random(40) . '.' . $extension,
            'local'
        );

        Requirement::updateOrCreate(
            $slot,
            [
                'file_path'         => $storedPath,
                'original_name'     => $originalName,
                'status'            => $newStatus,
                'submitted_at'      => now(),
                'offline_queued_at' => $queuedAt,
                'client_uuid'       => $uuid,
                'reviewed_at'       => null,
                'reviewed_by'       => null,
            ]
        );

        if ($oldPath && $oldPath !== $storedPath) {
            Storage::disk('local')->delete($oldPath);
        }

        // Only initial requirements move the student's acceptance status.
        if ($isInitial) {
            $statusColumn = $definition->stage === 'Internship' ? 'internship_status' : 'field_study_status';

            if (in_array($student->{$statusColumn}, ['requirements_incomplete', 'rejected'], true)) {
                $student->update([$statusColumn => 'pending_review']);
            }
        }

        $message = match ($newStatus) {
            Requirement::STATUS_RESUBMITTED => 'Requirement resubmitted. Your coordinator will review it again.',
            default                         => $existing
                                                ? 'File updated. Your coordinator will review the new file.'
                                                : 'Requirement submitted successfully.',
        };

        return $json
            ? $this->offlineOk($message, route($routeName, $query))
            : redirect()->route($routeName, $query)->with('success', $message);
    }

    /**
     * Stream the student's own file. Inline by default, or as a download with ?download=1.
     */
    public function show(Request $request, Requirement $requirement)
    {
        $student = $this->currentStudent();

        abort_unless($requirement->student_id === $student->id, 403, 'You do not have access to this file.');
        abort_if(empty($requirement->file_path), 404, 'No file submitted for this requirement.');
        abort_unless(Storage::disk('local')->exists($requirement->file_path), 404, 'File not found.');

        $name = $requirement->display_name;

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($requirement->file_path, $name);
        }

        return Storage::disk('local')->response($requirement->file_path, $name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
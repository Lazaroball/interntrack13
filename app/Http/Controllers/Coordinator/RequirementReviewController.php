<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Coordinator\Concerns\BuildsRequirementSchedule;
use App\Models\Deployment;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RequirementReviewController extends Controller
{
    use BuildsRequirementSchedule;

    private const STAGES = ['Field Study', 'Internship'];

    private const TABS = ['initial', 'ongoing'];

    private function resolveStage(Request $request): string
    {
        $stage = $request->get('stage', 'Field Study');

        return in_array($stage, self::STAGES, true) ? $stage : 'Field Study';
    }

    private function statusColumn(string $stage): string
    {
        return $stage === 'Internship' ? 'internship_status' : 'field_study_status';
    }

    /**
     * Required initial documents of this stage that are not approved yet
     * for the student (everyone's + the student's own extras).
     */
    private function missingRequiredInitial(Student $student, string $stage): Collection
    {
        $required = RequirementDefinition::active()
            ->forStage($stage)
            ->initial()
            ->appliesTo($student->id)
            ->where('is_required', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($required->isEmpty()) {
            return collect();
        }

        $approvedIds = Requirement::where('student_id', $student->id)
            ->whereNull('week_number')
            ->where('status', Requirement::STATUS_APPROVED)
            ->whereIn('requirement_definition_id', $required->pluck('id'))
            ->pluck('requirement_definition_id');

        return $required->reject(fn ($d) => $approvedIds->contains($d->id))->values();
    }

    /*
    |--------------------------------------------------------------------------
    | List
    |--------------------------------------------------------------------------
    */

    /**
     * GET /coordinator/requirements/review
     *     ?stage=Field Study|Internship&tab=initial|ongoing&program=..&block=..
     *
     * Counts are per STUDENT (a student with several waiting files counts once)
     * and cover every program and block of the stage.
     *
     * Field Study and Internship are separate lists: students imported straight
     * onto the Internship track (Program Type = Internship) never appear under
     * Field Study, unless they finished Field Study in the system.
     */
    public function index(Request $request)
    {
        $stage        = $this->resolveStage($request);
        $statusColumn = $this->statusColumn($stage);

        $tab = in_array($request->get('tab'), self::TABS, true) ? $request->get('tab') : 'initial';

        // Submission filter (Initial tab only): not_submitted | incomplete | all_submitted
        $submissionFilter = $request->get('submission');
        $progressMap = [
            'not_submitted' => 'grey',
            'incomplete'    => 'orange',
            'all_submitted' => 'green',
        ];
        if (! array_key_exists($submissionFilter, $progressMap)) {
            $submissionFilter = null;
        }

        $reviewableStatuses = $stage === 'Internship'
            ? ['pending_review', 'requirements_incomplete', 'accepted', 'rejected']
            : ['pending_review', 'requirements_incomplete', 'requirements_approved', 'accepted', 'rejected'];

        // ── Program: one program at a time ──
        $programs = Student::query()
            ->whereNull('archived_at')
            ->whereNotNull('program')
            ->where('program', '!=', '')
            ->distinct()
            ->orderBy('program')
            ->pluck('program');

        $selectedProgram = $programs->contains($request->get('program'))
            ? $request->get('program')
            : $programs->first();

        // ── Block: first block of the program by default ──
        $blocks = Student::query()
            ->whereNull('archived_at')
            ->where('program', $selectedProgram)
            ->whereNotNull('block')
            ->where('block', '!=', '')
            ->distinct()
            ->pluck('block')
            ->map(fn ($b) => (string) $b)
            ->sort(fn ($a, $b) => strnatcmp($a, $b))
            ->values();

        $selectedBlock = $blocks->contains((string) $request->get('block'))
            ? (string) $request->get('block')
            : $blocks->first();

        // EVERY student of this stage (all programs, all blocks).
        // Field Study list: leave out students who are on the Internship track
        // and never did Field Study here (they belong to the Internship list only).
        $allStudents = Student::query()
            ->whereNull('archived_at')
            ->whereIn($statusColumn, $reviewableStatuses)
            ->when($stage === 'Field Study', fn ($q) => $q
                ->whereRaw("LOWER(TRIM(COALESCE(program_type, ''))) != 'internship'"))

            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $stageDefinitions = RequirementDefinition::active()
            ->forStage($stage)
            ->get(['id', 'phase', 'is_required', 'student_id']);

        // Required initial definitions. A blank phase counts as initial.
        // Extras with a student_id only count for that student (see below).
        $requiredInitial = $stageDefinitions
            ->where('is_required', true)
            ->filter(fn ($d) => in_array($d->phase, [null, '', 'initial'], true))
            ->values();

        $submissionsByStudent = Requirement::whereIn('student_id', $allStudents->pluck('id'))
            ->whereIn('requirement_definition_id', $stageDefinitions->pluck('id'))
            ->get(['student_id', 'requirement_definition_id', 'week_number', 'file_path', 'status', 'submitted_at', 'created_at'])
            ->groupBy('student_id');

        $isUploaded = fn ($s) => filled($s->file_path) && $s->status !== Requirement::STATUS_REJECTED;

        foreach ($allStudents as $student) {
            $submissions = $submissionsByStudent->get($student->id, collect());

            $initialSubs = $submissions->whereNull('week_number');
            $ongoingSubs = $submissions->whereNotNull('week_number');

            // The student's required initial list: everyone's + their own extras.
            $requiredIds = $requiredInitial
                ->filter(fn ($d) => $d->student_id === null || (int) $d->student_id === $student->id)
                ->pluck('id');

            // ── Initial ──
            $uploadedIds = $initialSubs->filter($isUploaded)->pluck('requirement_definition_id')->unique();
            $approvedIds = $initialSubs->where('status', Requirement::STATUS_APPROVED)
                ->pluck('requirement_definition_id')->unique();

            $student->initial_required  = $requiredIds->count();
            $student->initial_submitted = $uploadedIds->intersect($requiredIds)->count();
            $student->initial_approved  = $approvedIds->intersect($requiredIds)->count();
            $student->initial_complete  = $student->initial_approved >= $student->initial_required;

            $student->submission_progress = $this->progressState(
                $student->initial_required,
                $student->initial_submitted
            );

            // ── Ongoing ──
            $ongoingFiled = $ongoingSubs->filter(fn ($s) => filled($s->file_path));

            $student->ongoing_submitted = $ongoingFiled->count();
            $student->ongoing_approved  = $ongoingFiled->where('status', Requirement::STATUS_APPROVED)->count();

            // Placeholder rule until the grading rubric exists.
            $student->ongoing_passed = $student->ongoing_submitted > 0
                && $student->ongoing_approved === $student->ongoing_submitted;

            // Initial tab: initial documents not all approved (this includes students
            // sent back after a new requirement was added). Ongoing tab: everyone else.
            $student->ongoing_active = $student->initial_complete
                || $student->{$statusColumn} === 'accepted';

            $student->to_review_count   = $submissions->whereIn('status', Requirement::NEEDS_REVIEW)->count();
            $student->resubmitted_count = $submissions->where('status', Requirement::STATUS_RESUBMITTED)->count();

            // ── Waiting for the coordinator (initial + ongoing + terminal files) ──
            $waiting = $submissions
                ->whereIn('status', Requirement::NEEDS_REVIEW)
                ->filter(fn ($s) => filled($s->file_path));

            $student->waiting_count = $waiting->count();
            $student->waiting_since = $waiting->isEmpty()
                ? null
                : $waiting->map(fn ($s) => optional($s->submitted_at ?? $s->created_at)->timestamp ?? PHP_INT_MAX)->min();
            $student->waiting_since_label = $student->waiting_since && $student->waiting_since !== PHP_INT_MAX
                ? Carbon::createFromTimestamp($student->waiting_since)->format('M d, g:i A')
                : null;
        }

        $isOngoingTab = $tab === 'ongoing';

        // ── Counts per STUDENT: every program and block ──
        $countFor = fn (Collection $group, bool $ongoing) => [
            'to_check'      => $group->where('ongoing_active', $ongoing)->where('waiting_count', '>', 0)->count(),
            'not_submitted' => $group->where('ongoing_active', $ongoing)->where('waiting_count', 0)->count(),
        ];

        $tabCounts = [
            'initial' => $countFor($allStudents, false)['to_check'],
            'ongoing' => $countFor($allStudents, true)['to_check'],
        ];

        $programStats = $allStudents
            ->groupBy('program')
            ->map(fn ($group) => $countFor($group, $isOngoingTab))
            ->all();

        $blockStats = $allStudents
            ->where('program', $selectedProgram)
            ->groupBy(fn ($s) => (string) $s->block)
            ->map(fn ($group) => $countFor($group, $isOngoingTab))
            ->all();

        // ── The list: this tab, program and block. Waiting students first, oldest submission first. ──
        $list = $allStudents
            ->where('ongoing_active', $isOngoingTab)
            ->when($selectedProgram !== null, fn ($c) => $c->where('program', $selectedProgram))
            ->when($selectedBlock !== null, fn ($c) => $c->filter(fn ($s) => (string) $s->block === $selectedBlock));

        $list = $list->sort(function ($a, $b) {
            $aWaiting = $a->waiting_count > 0;
            $bWaiting = $b->waiting_count > 0;

            if ($aWaiting !== $bWaiting) {
                return $aWaiting ? -1 : 1;
            }

            if ($aWaiting && $a->waiting_since !== $b->waiting_since) {
                return $a->waiting_since <=> $b->waiting_since;
            }

            return [strtolower((string) $a->last_name), strtolower((string) $a->first_name)]
                <=> [strtolower((string) $b->last_name), strtolower((string) $b->first_name)];
        });

        if ($tab === 'initial' && $submissionFilter) {
            $list = $list->filter(fn ($s) => $s->submission_progress === $progressMap[$submissionFilter]);
        }

        $list = $list->values();

        $perPage  = $isOngoingTab ? 60 : 15;
        $page     = LengthAwarePaginator::resolveCurrentPage();
        $students = new LengthAwarePaginator(
            $list->forPage($page, $perPage)->values(),
            $list->count(),
            $perPage,
            $page,
            [
                'path'  => $request->url(),
                'query' => array_merge($request->query(), [
                    'stage'   => $stage,
                    'tab'     => $tab,
                    'program' => $selectedProgram,
                    'block'   => $selectedBlock,
                ]),
            ]
        );

        return view('coordinator.requirements.review.index', compact(
            'students',
            'stage',
            'tab',
            'tabCounts',
            'programs',
            'programStats',
            'blocks',
            'blockStats',
            'selectedProgram',
            'selectedBlock',
            'statusColumn'
        ));
    }

    private function progressState(int $requiredCount, int $submittedCount): string
    {
        if ($requiredCount === 0) {
            return 'none';
        }

        if ($submittedCount === 0) {
            return 'grey';
        }

        if ($submittedCount < $requiredCount) {
            return 'orange';
        }

        return 'green';
    }

    /*
    |--------------------------------------------------------------------------
    | One student
    |--------------------------------------------------------------------------
    */

    /**
     * GET /coordinator/requirements/review/{student}?stage=Field Study|Internship
     *
     * $flow tells the page what to show:
     *   review           -> initial requirements + Accept button
     *   selecting_school -> accepted, the student has not chosen a school yet
     *   school_selected  -> school chosen, waiting for the coordinator (Deployment button)
     *   deployed         -> Ongoing + Terminal sections are available
     */
    public function show(Request $request, Student $student)
    {
        // With no ?stage= we open the stage the student is working in now.
        $stage = $request->filled('stage')
            ? $this->resolveStage($request)
            : $student->active_stage;

        if ($stage === 'Internship' && $student->internship_status === 'locked') {
            return redirect()
                ->route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Field Study'])
                ->with('error', 'Internship requirements are locked for this student.');
        }

        // A student on the Internship track has no Field Study here: open the Internship side.
        if ($stage === 'Field Study'
            && $student->is_internship_track
            && $student->field_study_completed_at === null
            && $student->internship_status !== 'locked') {
            return redirect()
                ->route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Internship']);
        }

        $stageStatus = $student->{$this->statusColumn($stage)};
        $accepted    = $stageStatus === 'accepted';

        // ── Initial requirements: everyone's + this student's extras ──
        $definitions = RequirementDefinition::active()
            ->forStage($stage)
            ->initial()
            ->appliesTo($student->id)
            ->orderByDesc('is_required')
            ->orderByRaw('student_id is not null')
            ->orderBy('name')
            ->get();

        $submissions = Requirement::where('student_id', $student->id)
            ->whereNull('week_number')
            ->whereIn('requirement_definition_id', $definitions->pluck('id'))
            ->orderBy('id')
            ->get()
            ->keyBy('requirement_definition_id');

        $initialRequiredApproved = $definitions
            ->filter(fn ($d) => $d->is_required)
            ->every(fn ($d) => optional($submissions->get($d->id))->status === Requirement::STATUS_APPROVED);

        // ── Deployment for this stage ──
        $deployment = $student->deployments()
            ->with('partnerSchool')
            ->where('program', $stage)
            ->where('status', '!=', 'cancelled')
            ->latest('id')
            ->first();

        $isDeployed = $deployment
            && $deployment->is_approved
            && $deployment->deployment_date !== null;

        $stageClosed = $stage === 'Internship'
            ? $student->internship_completed_at !== null
            : $student->field_study_completed_at !== null;

        $flow = match (true) {
            $stageClosed, $isDeployed => 'deployed',
            ! $accepted               => 'review',
            $deployment === null      => 'selecting_school',
            default                   => 'school_selected',
        };

        // ── Ongoing sections ──
        $schoolYear = $deployment?->school_year ?: StagePeriod::currentSchoolYear();
        $periods    = StagePeriod::allFor($schoolYear);

        $ongoingDefinitions = RequirementDefinition::active()
            ->forStage($stage)
            ->ongoing()
            ->appliesTo($student->id)
            ->with('schedules')
            ->orderByDesc('is_required')
            ->orderBy('name')
            ->get();

        $ongoingSubmissions = Requirement::with('requirementDefinition')
            ->where('student_id', $student->id)
            ->whereNotNull('week_number')
            ->whereHas('requirementDefinition', fn ($d) => $d->where('stage', $stage))
            ->orderBy('id')
            ->get();

        $sectionKeys = $stage === 'Internship'
            ? [StagePeriod::INTERNSHIP]
            : [StagePeriod::FIELD_STUDY_1, StagePeriod::FIELD_STUDY_2];

        $sections = [];

        foreach ($sectionKeys as $key) {
            $period = $periods->get($key);
            $defs   = $ongoingDefinitions->filter(fn ($d) => $d->period_key === $key)->values();
            $subs   = $ongoingSubmissions
                ->filter(fn ($s) => $s->requirementDefinition?->period_key === $key)
                ->values();

            $sections[] = [
                'key'          => $key,
                'label'        => $period->label(),
                'period'       => $period,
                'state'        => $period->state(),
                'last_week'    => $period->lastWeek(),
                'weeks'        => $this->buildWeeks($period, $defs, $subs),
                'definitions'  => $defs,
                'submitted'    => $subs->count(),
                'approved'     => $subs->where('status', Requirement::STATUS_APPROVED)->count(),
                'needs_review' => $subs->whereIn('status', Requirement::NEEDS_REVIEW)->count(),
            ];
        }

        // ── Terminal requirements: everyone's + this student's extras ──
        $terminalDefinitions = RequirementDefinition::active()
            ->forStage($stage)
            ->terminal()
            ->appliesTo($student->id)
            ->orderByDesc('is_required')
            ->orderBy('name')
            ->get();

        $terminalSubmissions = Requirement::where('student_id', $student->id)
            ->whereNull('week_number')
            ->whereIn('requirement_definition_id', $terminalDefinitions->pluck('id'))
            ->get()
            ->keyBy('requirement_definition_id');

        $needsReviewCount = $submissions->whereIn('status', Requirement::NEEDS_REVIEW)->count()
            + $ongoingSubmissions->whereIn('status', Requirement::NEEDS_REVIEW)->count()
            + $terminalSubmissions->whereIn('status', Requirement::NEEDS_REVIEW)->count();

        return view('coordinator.requirements.review.show', [
            'student'                 => $student,
            'stage'                   => $stage,
            'stageStatus'             => $stageStatus,
            'flow'                    => $flow,
            'accepted'                => $accepted,
            'deployment'              => $deployment,
            'stageClosed'             => $stageClosed,
            'internshipLocked'        => $student->internship_status === 'locked',
            'definitions'             => $definitions,
            'submissions'             => $submissions,
            'initialRequiredApproved' => $initialRequiredApproved,
            'schoolYear'              => $schoolYear,
            'sections'                => $sections,
            'needsReviewCount'        => $needsReviewCount,
            'openSection'             => session('open_section'),
            'terminalDefinitions'     => $terminalDefinitions,
            'terminalSubmissions'     => $terminalSubmissions,
        ]);
    }

    /**
     * Week => (whole-week rows + day => rows) for one period.
     * A row is ['definition' => ..., 'submission' => ?Requirement].
     * Scheduled slots inside the period come first (submitted or not);
     * submissions that no longer match the schedule are added so nothing is hidden.
     * per_week requirements go to the week's 'whole' list (day "any").
     *
     * Each week has 'whole_stats', 'review', 'done', 'total'; each day has 'stats'.
     * stats = ['total', 'done' (approved), 'review' (waiting for the coordinator)].
     */
    private function buildWeeks(StagePeriod $period, Collection $definitions, Collection $submissions): array
    {
        $today  = now()->startOfDay();
        $weeks  = [];
        $placed = [];
        $any    = RequirementSchedule::ANY_DAY;

        $slotIndex = $submissions->keyBy(
            fn ($s) => "{$s->requirement_definition_id}|{$s->week_number}|{$s->day_of_week}"
        );

        $ensureWeek = function (int $n) use (&$weeks, $period, $today): void {
            if (isset($weeks[$n])) {
                return;
            }

            $weekStart = $period->weekStart($n);

            $weeks[$n] = [
                'number' => $n,
                'start'  => $weekStart,
                'end'    => $weekStart?->copy()->addDays(6),
                'opened' => $weekStart === null || $weekStart->lte($today),
                'whole'  => [],
                'days'   => [],
            ];
        };

        $add = function (int $n, string $day, array $row) use (&$weeks, $ensureWeek, $period, $today, $any): void {
            $ensureWeek($n);

            if ($day === $any) {
                $weeks[$n]['whole'][] = $row;

                return;
            }

            if (! isset($weeks[$n]['days'][$day])) {
                $date = $period->slotDate($n, $day);

                $weeks[$n]['days'][$day] = [
                    'key'    => $day,
                    'label'  => ucfirst($day),
                    'date'   => $date,
                    'opened' => $date === null || $date->lte($today),
                    'rows'   => [],
                ];
            }

            $weeks[$n]['days'][$day]['rows'][] = $row;
        };

        if ($period->isConfigured()) {
            for ($n = 1; $n <= RequirementSchedule::MAX_WEEKS; $n++) {
                // Whole-week requirements: one row per week.
                if ($period->containsWeek($n)) {
                    foreach ($definitions as $definition) {
                        if (! $definition->isScheduledFor($n, $any)) {
                            continue;
                        }

                        $key = "{$definition->id}|{$n}|{$any}";
                        $placed[$key] = true;

                        $add($n, $any, [
                            'definition' => $definition,
                            'submission' => $slotIndex->get($key),
                        ]);
                    }
                }

                foreach (Deployment::DAYS as $day) {
                    $date = $period->slotDate($n, $day);

                    if (! $date || ! $period->containsDate($date)) {
                        continue;
                    }

                    foreach ($definitions as $definition) {
                        if (! $definition->isScheduledFor($n, $day)) {
                            continue;
                        }

                        $key = "{$definition->id}|{$n}|{$day}";
                        $placed[$key] = true;

                        $add($n, $day, [
                            'definition' => $definition,
                            'submission' => $slotIndex->get($key),
                        ]);
                    }
                }
            }
        }

        // Files that no longer match the schedule or the dates.
        foreach ($submissions as $submission) {
            $key = "{$submission->requirement_definition_id}|{$submission->week_number}|{$submission->day_of_week}";

            if (isset($placed[$key]) || ! $submission->requirementDefinition) {
                continue;
            }

            $add((int) $submission->week_number, (string) $submission->day_of_week, [
                'definition' => $submission->requirementDefinition,
                'submission' => $submission,
            ]);
        }

        ksort($weeks);

        $stats = function (array $rows): array {
            $subs = collect($rows)->pluck('submission')->filter();

            return [
                'total'  => count($rows),
                'done'   => $subs->where('status', Requirement::STATUS_APPROVED)->count(),
                'review' => $subs->whereIn('status', Requirement::NEEDS_REVIEW)->count(),
            ];
        };

        foreach ($weeks as $n => $week) {
            uksort(
                $week['days'],
                fn ($a, $b) => array_search($a, Deployment::DAYS, true) <=> array_search($b, Deployment::DAYS, true)
            );

            $week['whole_stats'] = $stats($week['whole']);

            $total  = $week['whole_stats']['total'];
            $done   = $week['whole_stats']['done'];
            $review = $week['whole_stats']['review'];

            foreach ($week['days'] as $key => $day) {
                $week['days'][$key]['stats'] = $stats($day['rows']);

                $total  += $week['days'][$key]['stats']['total'];
                $done   += $week['days'][$key]['stats']['done'];
                $review += $week['days'][$key]['stats']['review'];
            }

            $week['total']  = $total;
            $week['done']   = $done;
            $week['review'] = $review;

            $weeks[$n] = $week;
        }

        return $weeks;
    }

    /*
    |--------------------------------------------------------------------------
    | Extra initial requirement (one student, or everyone)
    |--------------------------------------------------------------------------
    */

    public function storeExtraRequirement(Request $request, Student $student)
    {
        $validated = $request->validate([
            'stage'       => ['required', 'in:Field Study,Internship'],
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scope'       => ['required', 'in:student,everyone'],
        ]);

        $stage = $validated['stage'];

        abort_if(
            $stage === 'Internship' && $student->internship_status === 'locked',
            422,
            'Internship requirements are locked for this student.'
        );

        $definition = RequirementDefinition::create([
            'name'        => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'stage'       => $stage,
            'phase'       => 'initial',
            'level'       => null,
            'semester'    => '1st Semester',
            'is_required' => true, // an added requirement always blocks acceptance
            'is_active'   => true,
            'created_by'  => optional(auth()->user()->coordinator)->id,
            'student_id'  => $validated['scope'] === 'student' ? $student->id : null,
        ]);

        // Accepted students who have not been placed yet go back to review,
        // so Accept is locked again until the new document is approved.
        $statusColumn = $this->statusColumn($stage);
        $completedCol = $stage === 'Internship' ? 'internship_completed_at' : 'field_study_completed_at';

        $reopened = Student::query()
            ->whereNull('archived_at')
            ->where($statusColumn, 'accepted')
            ->whereNull($completedCol)
            ->whereDoesntHave('deployments', fn ($d) => $d
                ->where('program', $stage)
                ->where('status', '!=', 'cancelled'))
            ->when($validated['scope'] === 'student', fn ($q) => $q->whereKey($student->id))
            ->update([$statusColumn => 'pending_review']);

        $message = $validated['scope'] === 'student'
            ? "\"{$definition->name}\" was added for {$student->full_name}."
            : "\"{$definition->name}\" was added for every student.";

        $message .= ' Accept stays locked until it is submitted and approved.';

        if ($reopened > 0) {
            $message .= " {$reopened} accepted student" . ($reopened === 1 ? '' : 's')
                . ' not yet placed ' . ($reopened === 1 ? 'was' : 'were') . ' sent back to Pending Review.';
        }

        return redirect()
            ->route('coordinator.requirements.review.show', ['student' => $student, 'stage' => $stage])
            ->with('success', $message);
    }

    /*
    |--------------------------------------------------------------------------
    | Extra ONGOING requirement for this student only
    |--------------------------------------------------------------------------
    */

    public function storeOngoingRequirement(Request $request, Student $student)
    {
        $isFs = $request->input('stage') === 'Field Study';

        $validated = $request->validate(array_merge([
            'stage'       => ['required', 'in:Field Study,Internship'],
            'level'       => [Rule::requiredIf($isFs), 'nullable', 'integer', 'in:1,2'],
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], $this->scheduleRules($request, true)), $this->scheduleMessages());

        $stage = $validated['stage'];

        abort_if(
            $stage === 'Internship' && $student->internship_status === 'locked',
            422,
            'Internship requirements are locked for this student.'
        );

        $rows  = $this->scheduleRows($validated, true);
        $level = $stage === 'Field Study' ? (int) $validated['level'] : null;

        $definition = DB::transaction(function () use ($validated, $student, $stage, $level, $rows) {
            $definition = RequirementDefinition::create([
                'name'            => trim($validated['name']),
                'description'     => $validated['description'] ?? null,
                'stage'           => $stage,
                'phase'           => 'ongoing',
                'submission_mode' => $validated['submission_mode'],
                'level'           => $level,
                'semester'        => '1st Semester',
                'is_required'     => true,
                'is_active'       => true,
                'created_by'      => optional(auth()->user()->coordinator)->id,
                'student_id'      => $student->id,
            ]);

            $this->syncSchedules($definition, $rows);

            return $definition;
        });

        return redirect()
            ->route('coordinator.requirements.review.show', ['student' => $student, 'stage' => $stage])
            ->with('success', "\"{$definition->name}\" was added for {$student->full_name}.")
            ->with('open_section', StagePeriod::keyFor($stage, $level));
    }

    /*
    |--------------------------------------------------------------------------
    | Review a document
    |--------------------------------------------------------------------------
    */

    public function updateSubmission(Request $request, Requirement $requirement)
    {
        $validated = $request->validate([
            'status'  => ['required', 'in:approved,rejected'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($requirement->status === Requirement::STATUS_REJECTED) {
            return back()->with('error', 'This document was already sent back. Wait for the student to resubmit it.');
        }

        if ($requirement->status === Requirement::STATUS_APPROVED && $validated['status'] === 'approved') {
            return back()->with('error', 'This document is already approved.');
        }

        $requirement->update([
            'status'      => $validated['status'],
            'remarks'     => filled($validated['remarks'] ?? null) ? trim($validated['remarks']) : null,
            'reviewed_at' => now(),
            'reviewed_by' => optional(auth()->user()->coordinator)->id,
        ]);

        return back()->with(
            'success',
            $validated['status'] === 'approved'
                ? 'Document approved. It is now locked for the student.'
                : 'Document sent back. The student can resubmit it.'
        );
    }

    public function file(Request $request, Requirement $requirement)
    {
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

    /*
    |--------------------------------------------------------------------------
    | Acceptance. Accept is only possible when every required initial
    | document is approved. "Request Resubmission" on a document is the
    | only way to send work back.
    |--------------------------------------------------------------------------
    */

    public function acceptFieldStudy(Student $student)
    {
        if ($student->field_study_status === 'accepted') {
            return back()->with('error', 'This student is already accepted for Field Study.');
        }

        $missing = $this->missingRequiredInitial($student, 'Field Study');

        if ($missing->isNotEmpty()) {
            return back()->with(
                'error',
                'Cannot accept yet. Still to be submitted and approved: ' . $missing->pluck('name')->implode(', ') . '.'
            );
        }

        $student->update(['field_study_status' => 'accepted']);

        return redirect()
            ->route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Field Study'])
            ->with('success', "{$student->full_name} has been accepted for Field Study.");
    }

    public function acceptInternship(Student $student)
    {
        abort_if(
            $student->internship_status === 'locked',
            422,
            'Internship requirements are locked for this student.'
        );

        abort_if(
            $student->internship_completed_at !== null,
            422,
            'This student has already completed the Internship.'
        );

        if ($student->internship_status === 'accepted') {
            return back()->with('error', 'This student is already accepted for Internship.');
        }

        $missing = $this->missingRequiredInitial($student, 'Internship');

        if ($missing->isNotEmpty()) {
            return back()->with(
                'error',
                'Cannot accept yet. Still to be submitted and approved: ' . $missing->pluck('name')->implode(', ') . '.'
            );
        }

        $student->update(['internship_status' => 'accepted']);

        return redirect()
            ->route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Internship'])
            ->with('success', "{$student->full_name} has been accepted for Internship. They can now choose an Internship school.");
    }
}
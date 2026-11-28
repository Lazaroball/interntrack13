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

    private const TABS = ['initial', 'ongoing', 'terminal'];

    private function resolveStage(Request $request): string
    {
        $stage = $request->get('stage', 'Field Study');

        return in_array($stage, self::STAGES, true) ? $stage : 'Field Study';
    }

    private function statusColumn(string $stage): string
    {
        return $stage === 'Internship' ? 'internship_status' : 'field_study_status';
    }
/** review | selecting_school | school_selected | deployed */
private function resolveFlow(bool $accepted, bool $stageClosed, ?Deployment $deployment): string
{
    $isDeployed = $deployment
        && $deployment->is_approved
        && $deployment->deployment_date !== null;

    return match (true) {
        $stageClosed, $isDeployed => 'deployed',
        ! $accepted               => 'review',
        $deployment === null      => 'selecting_school',
        default                   => 'school_selected',
    };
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

    /** One student, one phase: the counts and the single status the list shows. */
    private function summarize(int $required, int $approved, Collection $waitingFiles, int $rejected): array
    {
        $waiting = $waitingFiles->count();

        $state = match (true) {
            $waiting > 0                            => 'to_check',
            $required > 0 && $approved >= $required => 'completed',
            $rejected > 0                           => 'not_passed',
            $required > 0                           => 'not_submitted',
            default                                 => 'none',
        };

        $since = $waitingFiles
            ->map(fn ($s) => optional($s->submitted_at ?? $s->created_at)->timestamp)
            ->filter()
            ->min();

        return [
            'state'    => $state,
            'required' => $required,
            'approved' => $approved,
            'waiting'  => $waiting,
            'rejected' => $rejected,
            'sinceTs'  => $since,
            'since'    => $since ? Carbon::createFromTimestamp($since)->format('M d, g:i A') : null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | List
    |--------------------------------------------------------------------------
    */

    /**
     * GET /coordinator/requirements/review
     *     ?stage=Field Study|Internship&tab=initial|ongoing|terminal
     *     &status=..&program=..&block=..&q=..&page=..
     *
     * Counts are per STUDENT (a student with several waiting files counts once).
     * Program and Block are optional filters ("All" by default).
     *
     * Field Study and Internship are separate lists: students imported straight
     * onto the Internship track (Program Type = Internship) never appear under
     * Field Study.
     */
    public function index(Request $request)
    {
        $stage        = $this->resolveStage($request);
        $statusColumn = $this->statusColumn($stage);

        $tab = in_array($request->get('tab'), self::TABS, true) ? $request->get('tab') : 'initial';

        $reviewableStatuses = $stage === 'Internship'
            ? ['pending_review', 'requirements_incomplete', 'accepted', 'rejected']
            : ['pending_review', 'requirements_incomplete', 'requirements_approved', 'accepted', 'rejected'];

        // Every student of this stage (all programs, all blocks).
        $students = Student::query()
            ->whereNull('archived_at')
            ->whereIn($statusColumn, $reviewableStatuses)
            ->when($stage === 'Field Study', fn ($q) => $q
                ->whereRaw("LOWER(TRIM(COALESCE(program_type, ''))) != 'internship'"))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        // ── Definitions, split by phase ──
        $definitions = RequirementDefinition::active()
            ->forStage($stage)
            ->with('schedules')
            ->get();

        $initialDefs  = $definitions->filter(fn ($d) => in_array($d->phase, [null, '', 'initial'], true));
        $ongoingDefs  = $definitions->filter(fn ($d) => $d->phase === 'ongoing');
        $terminalDefs = $definitions->filter(fn ($d) => $d->phase === 'terminal');

        // Everyone's requirements + the student's own extras.
        $applies = fn (Collection $defs, Student $s) => $defs
            ->filter(fn ($d) => $d->student_id === null || (int) $d->student_id === $s->id);

        // ── Ongoing: which required slots are already due (date reached) ──
        $periods = StagePeriod::allFor(StagePeriod::currentSchoolYear());
        $today   = Carbon::today();
        $any     = RequirementSchedule::ANY_DAY;
        $dueKeys = [];

        foreach ($ongoingDefs->where('is_required', true) as $def) {
            $period = $periods->get($def->period_key);
            $keys   = [];

            if ($period && $period->isConfigured()) {
                for ($n = 1; $n <= RequirementSchedule::MAX_WEEKS; $n++) {
                    // Whole-week requirement: due once the week has started.
                    if ($period->containsWeek($n) && $def->isScheduledFor($n, $any)) {
                        $start = $period->weekStart($n);

                        if ($start && $start->lte($today)) {
                            $keys[] = "{$def->id}|{$n}|{$any}";
                        }
                    }

                    // Per-day requirement: due once that day has arrived.
                    foreach (Deployment::DAYS as $day) {
                        if (! $def->isScheduledFor($n, $day)) {
                            continue;
                        }

                        $date = $period->slotDate($n, $day);

                        if ($date && $period->containsDate($date) && $date->lte($today)) {
                            $keys[] = "{$def->id}|{$n}|{$day}";
                        }
                    }
                }
            }

            $dueKeys[$def->id] = $keys;
        }

        // Students who are deployed (only they have ongoing / terminal work).
        $deployedIds = Deployment::deployed()
            ->where('program', $stage)
            ->pluck('student_id')
            ->unique()
            ->flip()
            ->all();

        $submissionsByStudent = Requirement::whereIn('student_id', $students->pluck('id'))
            ->whereIn('requirement_definition_id', $definitions->pluck('id'))
            ->get(['student_id', 'requirement_definition_id', 'week_number', 'day_of_week', 'file_path', 'status', 'submitted_at', 'created_at'])
            ->groupBy('student_id');

        $filed = fn ($s) => filled($s->file_path);

        $rows = [];

        foreach ($students as $student) {
            $subs = $submissionsByStudent->get($student->id, collect());

            // ── Initial ──
            $myInitial   = $applies($initialDefs, $student);
            $initialSubs = $subs->whereNull('week_number')
                ->whereIn('requirement_definition_id', $myInitial->pluck('id')->all());
            $initialReq  = $myInitial->where('is_required', true)->pluck('id');

            $initial = $this->summarize(
                $initialReq->count(),
                $initialSubs->where('status', Requirement::STATUS_APPROVED)
                    ->pluck('requirement_definition_id')->unique()->intersect($initialReq)->count(),
                $initialSubs->whereIn('status', Requirement::NEEDS_REVIEW)->filter($filed),
                $initialSubs->where('status', Requirement::STATUS_REJECTED)->count()
            );

            $ongoing  = null;
            $terminal = null;

            if (isset($deployedIds[$student->id])) {
                              // ── Ongoing ──
                $myOngoing   = $applies($ongoingDefs, $student);
                $ongoingSubs = $subs->whereNotNull('week_number')
                    ->whereIn('requirement_definition_id', $myOngoing->pluck('id')->all());

                // Plain collections of strings (not Eloquent), so intersect() works.
                $due = collect($myOngoing->where('is_required', true)->all())
                    ->flatMap(fn ($d) => $dueKeys[$d->id] ?? [])
                    ->unique()
                    ->values();

                $approvedKeys = collect($ongoingSubs->where('status', Requirement::STATUS_APPROVED)->all())
                    ->map(fn ($s) => "{$s->requirement_definition_id}|{$s->week_number}|{$s->day_of_week}")
                    ->unique()
                    ->values();

                $ongoing = $this->summarize(
                    $due->count(),
                    $approvedKeys->intersect($due)->count(),
                    $ongoingSubs->whereIn('status', Requirement::NEEDS_REVIEW)->filter($filed),
                    $ongoingSubs->where('status', Requirement::STATUS_REJECTED)->count()
                );

                // ── Terminal ──
                $myTerminal   = $applies($terminalDefs, $student);
                $terminalSubs = $subs->whereNull('week_number')
                    ->whereIn('requirement_definition_id', $myTerminal->pluck('id')->all());
                $terminalReq  = $myTerminal->where('is_required', true)->pluck('id');

                $terminal = $this->summarize(
                    $terminalReq->count(),
                    $terminalSubs->where('status', Requirement::STATUS_APPROVED)
                        ->pluck('requirement_definition_id')->unique()->intersect($terminalReq)->count(),
                    $terminalSubs->whereIn('status', Requirement::NEEDS_REVIEW)->filter($filed),
                    $terminalSubs->where('status', Requirement::STATUS_REJECTED)->count()
                );
            }

            $rows[] = [
                'id'            => $student->id,
                'name'          => $student->full_name,
                'sortName'      => strtolower($student->last_name . ' ' . $student->first_name),
                'studentNumber' => $student->student_number,
                'program'       => $student->program,
                'block'         => $student->block !== null && $student->block !== '' ? (string) $student->block : null,
                'statusLabel'   => $stage === 'Internship'
                    ? $student->internship_status_label
                    : $student->field_study_status_label,
                'reviewUrl'     => route('coordinator.requirements.review.show', ['student' => $student->id, 'stage' => $stage]),
                'phases'        => [
                    'initial'  => $initial,
                    'ongoing'  => $ongoing,
                    'terminal' => $terminal,
                ],
            ];
        }

        $rows = collect($rows);

        // ══════════════ Filters, counts, sorting, pagination ══════════════

        $status = $request->get('status');
        if (! in_array($status, ['to_check', 'not_submitted', 'not_passed', 'completed'], true)) {
            $status = null;
        }

        $search = trim((string) $request->get('q', ''));

        // Only students that have this tab (Ongoing / Terminal: deployed students only).
        $tabRows = $rows->filter(fn ($r) => $r['phases'][$tab] !== null)->values();

        // Program: optional, "All" by default.
        $programs = $tabRows->pluck('program')->filter()->unique()->sort()->values();

        $selectedProgram = $programs->contains($request->get('program'))
            ? $request->get('program')
            : null;

        // Block: optional, limited to the selected program.
        $blocks = $tabRows
            ->when($selectedProgram, fn ($c) => $c->where('program', $selectedProgram))
            ->pluck('block')->filter()->unique()
            ->sort(fn ($a, $b) => strnatcmp($a, $b))
            ->values();

        $selectedBlock = $blocks->contains((string) $request->get('block'))
            ? (string) $request->get('block')
            : null;

        // Distinct-student counts for one group of rows (this tab).
        $count = fn (Collection $group) => [
            'total'         => $group->count(),
            'to_check'      => $group->filter(fn ($r) => $r['phases'][$tab]['state'] === 'to_check')->count(),
            'not_submitted' => $group->filter(fn ($r) => $r['phases'][$tab]['state'] === 'not_submitted')->count(),
            'not_passed'    => $group->filter(fn ($r) => $r['phases'][$tab]['state'] === 'not_passed')->count(),
            'completed'     => $group->filter(fn ($r) => $r['phases'][$tab]['state'] === 'completed')->count(),
        ];

        $inScope = fn ($r) => (! $selectedProgram || $r['program'] === $selectedProgram)
            && (! $selectedBlock || $r['block'] === $selectedBlock);

        // Number on each tab: students waiting for the coordinator (selected program + block).
        $tabCounts = [];
        foreach (self::TABS as $t) {
            $tabCounts[$t] = $rows
                ->filter(fn ($r) => $r['phases'][$t] !== null && $inScope($r))
                ->filter(fn ($r) => $r['phases'][$t]['state'] === 'to_check')
                ->count();
        }

        // Counts shown in the Program and Block dropdowns.
        $programStats = $tabRows->groupBy('program')->map($count)->all();

        $blockStats = $tabRows
            ->when($selectedProgram, fn ($c) => $c->where('program', $selectedProgram))
            ->groupBy('block')
            ->map($count)
            ->all();

        // Status buttons: selected program + block, before the status filter and search.
        $scope      = $tabRows->filter($inScope)->values();
        $chipCounts = $count($scope);

        // ── The list ──
        $list = $scope
            ->when($status, fn ($c) => $c->filter(fn ($r) => $r['phases'][$tab]['state'] === $status))
            ->when($search !== '', fn ($c) => $c->filter(function ($r) use ($search) {
                foreach ([$r['name'], $r['studentNumber'], $r['program'], $r['block']] as $field) {
                    if ($field !== null && stripos((string) $field, $search) !== false) {
                        return true;
                    }
                }

                return false;
            }));

        // To check first (oldest waiting file first), then not passed, didn't submit, completed last.
        $rank = ['to_check' => 0, 'not_passed' => 1, 'not_submitted' => 2, 'none' => 3, 'completed' => 4];

        $list = $list->sort(function ($a, $b) use ($tab, $rank) {
            $pa = $a['phases'][$tab];
            $pb = $b['phases'][$tab];

            $ra = $rank[$pa['state']] ?? 3;
            $rb = $rank[$pb['state']] ?? 3;

            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            if ($pa['state'] === 'to_check' && $pa['sinceTs'] !== $pb['sinceTs']) {
                return ($pa['sinceTs'] ?? PHP_INT_MAX) <=> ($pb['sinceTs'] ?? PHP_INT_MAX);
            }

            return $a['sortName'] <=> $b['sortName'];
        })->values();

        // ── Pagination ──
        $perPage = 25;
        $page    = LengthAwarePaginator::resolveCurrentPage();

        $paginator = new LengthAwarePaginator(
            $list->forPage($page, $perPage)->values(),
            $list->count(),
            $perPage,
            $page,
            [
                'path'  => $request->url(),
                'query' => array_filter([
                    'stage'   => $stage,
                    'tab'     => $tab,
                    'status'  => $status,
                    'program' => $selectedProgram,
                    'block'   => $selectedBlock,
                    'q'       => $search !== '' ? $search : null,
                ], fn ($v) => $v !== null && $v !== ''),
            ]
        );

        return view('coordinator.requirements.review.index', [
            'students'        => $paginator,
            'stage'           => $stage,
            'tab'             => $tab,
            'status'          => $status,
            'search'          => $search,
            'tabCounts'       => $tabCounts,
            'chipCounts'      => $chipCounts,
            'programs'        => $programs,
            'programStats'    => $programStats,
            'selectedProgram' => $selectedProgram,
            'blocks'          => $blocks,
            'blockStats'      => $blockStats,
            'selectedBlock'   => $selectedBlock,
        ]);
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

    $statusColumn = $this->statusColumn($stage);
    $completedCol = $stage === 'Internship' ? 'internship_completed_at' : 'field_study_completed_at';

    // Same rule as the button: only before acceptance, or once deployed.
    $deployment = $student->deployments()
        ->where('program', $stage)
        ->where('status', '!=', 'cancelled')
        ->latest('id')
        ->first();

    $closed = $student->{$completedCol} !== null;
    $flow   = $this->resolveFlow($student->{$statusColumn} === 'accepted', $closed, $deployment);

    if ($closed) {
        return back()->with('error', "This student's {$stage} is already completed.");
    }

    if (in_array($flow, ['selecting_school', 'school_selected'], true)) {
        return back()->with(
            'error',
            'You cannot add a requirement while the student is choosing a school or waiting for deployment.'
        );
    }

    $definition = RequirementDefinition::create([
        'name'        => trim($validated['name']),
        'description' => $validated['description'] ?? null,
        'stage'       => $stage,
        'phase'       => 'initial',
        'level'       => null,
        'semester'    => '1st Semester',
        'is_required' => true,
        'is_active'   => true,
        'created_by'  => optional(auth()->user()->coordinator)->id,
        'student_id'  => $validated['scope'] === 'student' ? $student->id : null,
    ]);

    // Read the ids first, then update by id. One UPDATE with a subquery on
    // `students` is what caused error 1093.
    $ids = Student::query()
        ->whereNull('archived_at')
        ->where($statusColumn, 'accepted')
        ->whereNull($completedCol)
        ->whereDoesntHave('deployments', fn ($d) => $d
            ->where('program', $stage)
            ->where('status', '!=', 'cancelled'))
        ->when($validated['scope'] === 'student', fn ($q) => $q->whereKey($student->id))
        ->pluck('id');

    $reopened = $ids->isEmpty()
        ? 0
        : Student::whereIn('id', $ids)->update([$statusColumn => 'pending_review']);

    $message = $validated['scope'] === 'student'
        ? "\"{$definition->name}\" was added for {$student->full_name}."
        : "\"{$definition->name}\" was added for every student.";

    if ($reopened > 0) {
        $message .= " {$reopened} accepted student" . ($reopened === 1 ? '' : 's')
            . ' not yet placed ' . ($reopened === 1 ? 'was' : 'were')
            . ' sent back to Pending Review. Accept again after the new document is approved.';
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
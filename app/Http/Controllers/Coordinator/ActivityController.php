<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Coordinator\Concerns\BuildsRequirementSchedule;
use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\ActivityPeriod;
use App\Models\ActivityScore;
use App\Models\ActivitySubmission;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityController extends Controller
{
    use BuildsRequirementSchedule;

    /** Long program names (older imports) -> the short code used everywhere else. */
    private const PROGRAM_ALIASES = [
        'bachelor of elementary education (beed)'                 => 'BEED',
        'bachelor of physical education (bped)'                   => 'BPED',
        'bachelor of early childhood education (beced)'           => 'BECED',
        'bachelor of secondary education (bsed) - social studies' => 'BSED-SS',
    ];

    /*
    |--------------------------------------------------------------------------
    | Small helpers
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | Who grades what (the Supervising Teacher version overrides these)
    |--------------------------------------------------------------------------
    | Field Study 1 and 2 are graded by the program's Supervising Teacher; the
    | coordinator only views them. The coordinator grades Internship.
    */

    /** Route name prefix of these pages. */
    protected function rp(): string
    {
        return 'coordinator.activities';
    }

    /** Can this user grade activities of this stage? */
    protected function canGrade(string $stage): bool
    {
        return $stage === 'Internship';
    }

    /** Limit the student list (the coordinator sees everyone). */
    protected function scopeStudents($query)
    {
        return $query;
    }

    /** May this user open this student? (the coordinator may open everyone) */
    protected function authorizeStudent(Student $student): void
    {
    }

    /** Who graded, for activity_scores (score) or activity_submissions (review). */
    protected function graderFill(Request $request, bool $forSubmission = false): array
    {
        $id = optional($request->user()->coordinator)->id;

        return $forSubmission ? ['reviewed_by' => $id] : ['checked_by' => $id];
    }

    /** Extra variables for the shared views. */
    protected function viewContext(string $stage, ?Student $student = null): array
    {
        $st = $student ? \App\Models\SupervisingTeacher::forProgram($student->program) : null;

        return [
            'rp'        => $this->rp(),
            'canGrade'  => $this->canGrade($stage),
            'navbar'    => 'coordinator.partials.navbar',
            'roleLabel' => 'Coordinator',
            'isCoordinator' => true,
            'viewOnlyNote'  => $this->canGrade($stage) ? null
                : 'View only. Field Study activities are graded by the program\'s Supervising Teacher'
                    . ($student ? ($st ? " ({$st->full_name})." : '. No Supervising Teacher is assigned to ' . ($student->program ?: 'this program') . ' yet.') : '.'),
        ];
    }

    protected function cannotGrade(string $stage)
    {
        return back()->with('error', $stage === 'Internship'
            ? 'Internship activities are graded by the coordinator. You can only view them.'
            : 'Field Study activities are graded by the Supervising Teacher. You can only view them.');
    }

    /** Activities use their OWN stage dates, never the Requirement dates. */
    protected function periodFor(string $schoolYear, string $key): StagePeriod
    {
        return ActivityPeriod::resolve($schoolYear, $key);
    }

    protected function scheduleDatesPage(): string
    {
        return 'Activities';
    }

    protected function programCode(?string $program): string
    {
        $raw = trim((string) $program);
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', str_replace(['–', '—'], '-', $raw)));

        return self::PROGRAM_ALIASES[$key] ?? $raw;
    }

    protected function stage(Request $r): string
    {
        return $r->query('stage', $r->input('stage')) === 'Internship' ? 'Internship' : 'Field Study';
    }

    protected function level(Request $r, string $stage): ?int
    {
        if ($stage === 'Internship') {
            return null;
        }

        return (int) $r->query('level', $r->input('level')) === 2 ? 2 : 1;
    }

    protected function locked(Student $s, string $stage, ?int $level): bool
    {
        return $s->activitiesLocked($stage, $level);
    }

    /** A student can only be opened / graded in the stage and level they are actually in. */
    protected function guardStage(Student $s, string $stage, ?int $level): void
    {
        abort_unless(
            $s->isOnActivityStage($stage, $level),
            404,
            'This student is not in that stage.'
        );
    }

    protected function baseRules(Request $r): array
    {
        return [
            'stage'          => ['required', 'in:Field Study,Internship'],
            'level'          => [Rule::requiredIf($r->input('stage') === 'Field Study'), 'nullable', 'in:1,2'],
            'name'           => ['required', 'string', 'max:255'],
            'description'    => ['nullable', 'string', 'max:2000'],
            'max_points'     => ['required', 'integer', 'min:1', 'max:1000'],
            'passing_points' => ['nullable', 'integer', 'min:0', 'lte:max_points'],
        ];
    }

    protected function passingDefault(int|float $max): int
    {
        return (int) round((float) $max * (float) config('grading.passing_grade', 75) / 100);
    }

    /** The week dropdown options of each stage (Activity dates). */
    protected function periodLimits(): array
    {
        return ActivityPeriod::allFor(StagePeriod::currentSchoolYear())->map(fn (StagePeriod $p) => [
            'label' => $p->label(),
            'weeks' => $p->weekOptions(),
        ])->all();
    }

    /** Recompute whatever depends on the activity points of this student. */
    protected function refreshGrades(Request $request, Student $student, string $stage, ?int $level): void
    {
        if ($stage === 'Field Study') {
            $student->syncFieldStudyResult($level ?? 1, $request->user()->id);

            return;
        }

        Evaluation::where('student_id', $student->id)
                        ->whereNotNull('confirmed_at')->get()
            ->each(fn (Evaluation $e) => $e->tryFinalize($request->user()->id));
    }

    /** Weeks + rows of one student for the grading page and the save step. */
    protected function weeksFor(Student $student, string $stage, ?int $level): array
    {
        $period = ActivityPeriod::resolve(
            Activity::schoolYearFor($student, $stage),
            StagePeriod::keyFor($stage, $level)
        );

        $activities = Activity::active()->forStage($stage)->forLevel($level)->appliesTo($student->id)
            ->with('schedules')->orderBy('name')->get();

        $scores = ActivityScore::where('student_id', $student->id)
            ->whereIn('activity_id', $activities->pluck('id'))->get();

        $submissions = ActivitySubmission::where('student_id', $student->id)
            ->whereIn('activity_id', $activities->pluck('id'))->get();

        return [$period, $activities, Activity::buildWeeks($period, $activities, $scores, $submissions)];
    }

    /*
    |--------------------------------------------------------------------------
    | Definitions (list, add, edit)
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $schoolYears = StagePeriod::schoolYearOptions()
            ->merge(ActivityPeriod::query()->distinct()->pluck('school_year'))
            ->unique()->sortDesc()->values();

        $schoolYear = $schoolYears->contains($request->query('school_year'))
            ? $request->query('school_year')
            : StagePeriod::currentSchoolYear();

        $periods = ActivityPeriod::allFor($schoolYear);

        $activities = Activity::everyone()
            ->with('schedules')->withCount(['scores', 'submissions'])
            ->orderBy('name')->get();

        $groups = collect(ActivityPeriod::KEYS)->map(fn ($key) => [
            'key'        => $key,
            'period'     => $periods->get($key),
            'stage'      => $key === StagePeriod::INTERNSHIP ? 'Internship' : 'Field Study',
            'level'      => match ($key) {
                StagePeriod::FIELD_STUDY_1 => 1,
                StagePeriod::FIELD_STUDY_2 => 2,
                default                    => null,
            },
            'activities' => $activities->filter(fn (Activity $a) => $a->period_key === $key)->values(),
        ]);

        return view('coordinator.activities.index', [
            'groups'            => $groups,
            'periods'           => $periods,
            'schoolYear'        => $schoolYear,
            'schoolYears'       => $schoolYears,
            'studentExtraCount' => Activity::whereNotNull('student_id')->count(),
        ]);
    }

    public function create(Request $request)
    {
        $stage = $this->stage($request);

        return view('coordinator.activities.create', [
            'stage'        => $stage,
            'level'        => $this->level($request, $stage),
            'periodLimits' => $this->periodLimits(),
            'rangesInit'   => [],
        ]);
    }

    public function edit(Activity $activity)
    {
        abort_if($activity->student_id !== null, 404);

        $activity->load('schedules');

        $period = ActivityPeriod::allFor(StagePeriod::currentSchoolYear())->get($activity->period_key);

        return view('coordinator.activities.edit', [
            'activity'     => $activity,
            'periodLimits' => $this->periodLimits(),
            'rangesInit'   => $activity->rangesFor($period),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(
            array_merge($this->baseRules($request), $this->scheduleRules($request, true)),
            $this->scheduleMessages()
        );

        $rows  = $this->scheduleRows($data, true);
        $stage = $data['stage'];
        $level = $stage === 'Field Study' ? (int) $data['level'] : null;

        $activity = DB::transaction(function () use ($data, $request, $stage, $level, $rows) {
            $activity = Activity::create([
                'stage'           => $stage,
                'level'           => $level,
                'name'            => trim($data['name']),
                'description'     => $data['description'] ?? null,
                'submission_mode' => $data['submission_mode'],
                'max_points'      => $data['max_points'],
                'passing_points'  => $data['passing_points'] ?? $this->passingDefault($data['max_points']),
                'is_required'     => $request->boolean('is_required', true),
                'is_active'       => true,
                'student_id'      => null,
                'created_by'      => optional($request->user()->coordinator)->id,
            ]);

            $this->syncSchedules($activity, $rows);

            return $activity;
        });

        return redirect()
            ->route('coordinator.activities.index')
            ->with('success', "Activity \"{$activity->name}\" created.");
    }

    public function update(Request $request, Activity $activity)
    {
        abort_if($activity->student_id !== null, 404);

        $data = $request->validate(
            array_merge([
                'name'           => ['required', 'string', 'max:255'],
                'description'    => ['nullable', 'string', 'max:2000'],
                'max_points'     => ['required', 'integer', 'min:1', 'max:1000'],
                'passing_points' => ['nullable', 'integer', 'min:0', 'lte:max_points'],
            ], $this->scheduleRules($request, true)),
            $this->scheduleMessages()
        );

        if ($activity->submission_mode !== $data['submission_mode']
            && ($activity->scores()->exists() || $activity->submissions()->exists())) {
            return back()->withInput()->withErrors([
                'submission_mode' => 'Students already have files or points on this activity, so its submission mode cannot be changed. Add a new activity instead.',
            ]);
        }

        $highest = (float) $activity->scores()->max('earned_points');

        if ($highest > (float) $data['max_points']) {
            return back()->withInput()->with('error', "A student already has {$highest} points on this activity, so the maximum cannot be lower than that.");
        }

        // The stage and level of an activity never change.
        $rows = $this->scheduleRows(
            array_merge($data, ['stage' => $activity->stage, 'level' => $activity->level]),
            true
        );

        DB::transaction(function () use ($activity, $data, $request, $rows) {
            $activity->update([
                'name'            => trim($data['name']),
                'description'     => $data['description'] ?? null,
                'submission_mode' => $data['submission_mode'],
                'max_points'      => $data['max_points'],
                'passing_points'  => $data['passing_points'] ?? $this->passingDefault($data['max_points']),
                'is_required'     => $request->boolean('is_required'),
            ]);

            $this->syncSchedules($activity, $rows);
        });

        Student::whereIn('id', $activity->scores()->pluck('student_id'))->get()
            ->reject(fn (Student $s) => $this->locked($s, $activity->stage, $activity->level))
            ->each(fn (Student $s) => $this->refreshGrades($request, $s, $activity->stage, $activity->level));

        return redirect()->route('coordinator.activities.index')->with('success', 'Activity updated.');
    }

    public function toggle(Request $request, Activity $activity)
    {
        $activity->update(['is_active' => ! $activity->is_active]);

        Student::whereIn('id', $activity->scores()->pluck('student_id'))->get()
            ->reject(fn (Student $s) => $this->locked($s, $activity->stage, $activity->level))
            ->each(fn (Student $s) => $this->refreshGrades($request, $s, $activity->stage, $activity->level));

        return back()->with('success', $activity->is_active ? 'Activity is active.' : 'Activity is hidden and no longer counts.');
    }

    public function destroy(Activity $activity)
    {
        if ($activity->scores()->exists() || $activity->submissions()->exists()) {
            return back()->with('error', 'Students already have files or points on this activity. Hide it instead of deleting it.');
        }

        DB::transaction(function () use ($activity) {
            $activity->schedules()->delete();
            $activity->delete();
        });

        return back()->with('success', 'Activity deleted.');
    }

    /*
    |--------------------------------------------------------------------------
    | Stage dates of ACTIVITIES (own table, reopen and close like Requirements)
    |--------------------------------------------------------------------------
    */

    public function updatePeriods(Request $request)
    {
        $data = $request->validate([
            'school_year'          => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'periods'              => ['required', 'array'],
            'periods.*.start_date' => ['nullable', 'date'],
            'periods.*.end_date'   => ['nullable', 'date'],
        ]);

        $errors = [];

        foreach (ActivityPeriod::KEYS as $key) {
            $row = $data['periods'][$key] ?? null;

            if ($row === null) {
                continue;
            }

            $start = $row['start_date'] ?? null;
            $end   = $row['end_date'] ?? null;
            $label = ActivityPeriod::LABELS[$key];

            if ($end && ! $start) {
                $errors["periods.{$key}.start_date"] = "Set a start date for {$label} before setting an end date.";
            } elseif ($start && $end && $end < $start) {
                $errors["periods.{$key}.end_date"] = "The {$label} end date must be on or after its start date.";
            } elseif ($start && $end) {
                $weeks = (int) floor(
                    Carbon::parse($start)->startOfDay()->diffInDays(Carbon::parse($end)->startOfDay(), false) / 7
                ) + 1;

                if ($weeks > RequirementSchedule::MAX_WEEKS) {
                    $errors["periods.{$key}.end_date"] = "The {$label} dates cover {$weeks} weeks. The most supported is "
                        . RequirementSchedule::MAX_WEEKS . ' weeks (one year).';
                }
            }
        }

        // Dates must stay inside the admin's Field Study / Internship dates (unchanged old dates are only flagged).
        foreach (ActivityPeriod::KEYS as $key) {
            $row = $data['periods'][$key] ?? null;

            if ($row === null || isset($errors["periods.{$key}.start_date"]) || isset($errors["periods.{$key}.end_date"])) {
                continue;
            }

            $existing = ActivityPeriod::resolve($data['school_year'], $key);

            if ($message = \App\Models\TermWindow::limitError($data['school_year'], $key, $row['start_date'] ?? null, $row['end_date'] ?? null, $existing)) {
                $errors["periods.{$key}.start_date"] = $message;
            }
        }

        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        DB::transaction(function () use ($data) {
            foreach (ActivityPeriod::KEYS as $key) {
                if (! array_key_exists($key, $data['periods'])) {
                    continue;
                }

                $start = $data['periods'][$key]['start_date'] ?? null;
                $end   = $data['periods'][$key]['end_date'] ?? null;
                $match = ['school_year' => $data['school_year'], 'stage_key' => $key];

                if (! $start) {
                    ActivityPeriod::where($match)->delete();
                    continue;
                }

                // reopened_until is left alone on purpose.
                ActivityPeriod::updateOrCreate($match, ['start_date' => $start, 'end_date' => $end ?: null]);
            }
        });

        return redirect()
            ->route('coordinator.activities.index', ['school_year' => $data['school_year']])
            ->with('success', 'Activity stage dates saved.');
    }

    /** Reopen a stage's activities for everyone until a chosen date. */
    public function reopenPeriod(Request $request)
    {
        $data = $request->validate([
            'school_year'    => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'stage_key'      => ['required', Rule::in(ActivityPeriod::KEYS)],
            'reopened_until' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $period = ActivityPeriod::resolve($data['school_year'], $data['stage_key']);

        if (! $period->isConfigured()) {
            return back()->with('error', "Set a start date for {$period->label()} first.");
        }

        if ($message = \App\Models\TermWindow::reopenError($data['school_year'], $data['stage_key'], $data['reopened_until'])) {
            return back()->with('error', $message);
        }

        $period->reopened_until = $data['reopened_until'];
        $period->save();

        return redirect()
            ->route('coordinator.activities.index', ['school_year' => $data['school_year']])
            ->with('success', "{$period->label()} activities are open for submissions until " . $period->reopened_until->format('M d, Y') . '.');
    }

    /** End a reopening right away. */
    public function closeReopened(Request $request)
    {
        $data = $request->validate([
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'stage_key'   => ['required', Rule::in(ActivityPeriod::KEYS)],
        ]);

        ActivityPeriod::where('school_year', $data['school_year'])
            ->where('stage_key', $data['stage_key'])
            ->update(['reopened_until' => null]);

        return redirect()
            ->route('coordinator.activities.index', ['school_year' => $data['school_year']])
            ->with('success', 'Reopening ended.');
    }

    /*
    |--------------------------------------------------------------------------
    | Review list: who submitted, which program and block, and when
    |--------------------------------------------------------------------------
    */

    /**
     * GET /coordinator/activities/students?stage=&level=&program=&block=&show=
     *
     * Only students who are really in this stage / level (see Student::scopeOnActivityStage):
     *   Internship  = Internship track.
     *   Field Study 1 = Field Study track, FS1 not cleared yet.
     *   Field Study 2 = Field Study track, FS1 cleared.
     *
     * Files waiting for checking first (earliest submission first), then students
     * whose files are all checked, then students who have not submitted.
     * show=accepted (default) = students who can already submit. show=all = everyone on the stage.
     */
    public function students(Request $request)
    {
        $stage = $this->stage($request);
        $level = $this->level($request, $stage);
        $show  = $request->query('show') === 'all' ? 'all' : 'accepted';

        $statusColumn = $stage === 'Internship' ? 'internship_status' : 'field_study_status';

        $all = $this->scopeStudents(Student::query())
            ->whereNull('archived_at')
            ->onActivityStage($stage, $level, $show === 'all')
            ->when($show === 'accepted', fn ($q) => $q->where($statusColumn, 'accepted'))
            ->orderBy('last_name')->orderBy('first_name')
            ->get();

        // ── One query for every student's files of this stage / level ──
        $waitingStatuses = "'" . implode("','", ActivitySubmission::NEEDS_REVIEW) . "'";

        $files = ActivitySubmission::query()
            ->join('activities', 'activities.id', '=', 'activity_submissions.activity_id')
            ->where('activities.stage', $stage)
            ->when($level, fn ($q) => $q->where('activities.level', $level))
            ->whereIn('activity_submissions.student_id', $all->pluck('id'))
            ->whereNotNull('activity_submissions.file_path')
            ->selectRaw("
                activity_submissions.student_id,
                COUNT(*) AS submitted,
                SUM(CASE WHEN activity_submissions.status IN ({$waitingStatuses}) THEN 1 ELSE 0 END) AS waiting,
                MIN(CASE WHEN activity_submissions.status IN ({$waitingStatuses}) THEN activity_submissions.submitted_at END) AS waiting_since,
                MAX(activity_submissions.submitted_at) AS last_submitted
            ")
            ->groupBy('activity_submissions.student_id')
            ->get()
            ->keyBy('student_id');

        foreach ($all as $s) {
            $f = $files->get($s->id);

            $s->program_code       = $this->programCode($s->program);
            $s->act_submitted      = (int) ($f->submitted ?? 0);
            $s->act_waiting        = (int) ($f->waiting ?? 0);
            $s->act_waiting_since  = $f?->waiting_since ? Carbon::parse($f->waiting_since) : null;
            $s->act_last_submitted = $f?->last_submitted ? Carbon::parse($f->last_submitted) : null;
        }

        $countFor = fn ($group) => [
            'total'         => $group->count(),
            'to_check'      => $group->where('act_waiting', '>', 0)->count(),
            'not_submitted' => $group->where('act_submitted', 0)->count(),
        ];

        // ── Program and block ("all" = no filter) ──
        $programs = $all->pluck('program_code')->filter()->unique()->sort()->values();

        $selectedProgram = $programs->contains($request->query('program')) ? $request->query('program') : 'all';

        $scope = $selectedProgram === 'all' ? $all : $all->where('program_code', $selectedProgram);

        $blocks = $scope->pluck('block')->filter()->map(fn ($b) => (string) $b)->unique()
            ->sort(fn ($a, $b) => strnatcmp($a, $b))->values();

        $selectedBlock = $blocks->contains((string) $request->query('block')) ? (string) $request->query('block') : 'all';

        $programStats = $all->groupBy('program_code')->map($countFor)->all();
        $blockStats   = $scope->groupBy(fn ($s) => (string) $s->block)->map($countFor)->all();
        $allStats     = $countFor($all);
        $scopeStats   = $countFor($scope);

        // ── The list ──
        $list = $selectedBlock === 'all'
            ? $scope
            : $scope->filter(fn ($s) => (string) $s->block === $selectedBlock);

        $rank = fn ($s) => $s->act_waiting > 0 ? 0 : ($s->act_submitted > 0 ? 1 : 2);

        $list = $list->sort(function ($a, $b) use ($rank) {
            if ($rank($a) !== $rank($b)) {
                return $rank($a) <=> $rank($b);
            }

            if ($rank($a) === 0 && $a->act_waiting_since && $b->act_waiting_since
                && ! $a->act_waiting_since->equalTo($b->act_waiting_since)) {
                return $a->act_waiting_since->timestamp <=> $b->act_waiting_since->timestamp;
            }

            return [strtolower((string) $a->last_name), strtolower((string) $a->first_name)]
                <=> [strtolower((string) $b->last_name), strtolower((string) $b->first_name)];
        })->values();

        $perPage  = 20;
        $page     = LengthAwarePaginator::resolveCurrentPage();
        $students = new LengthAwarePaginator(
            $list->forPage($page, $perPage)->values(),
            $list->count(),
            $perPage,
            $page,
            [
                'path'  => $request->url(),
                'query' => array_filter([
                    'stage' => $stage, 'level' => $level, 'show' => $show,
                    'program' => $selectedProgram, 'block' => $selectedBlock,
                ]),
            ]
        );

        $summaries = $students->getCollection()
            ->mapWithKeys(fn (Student $s) => [$s->id => Activity::summaryFor($s, $stage, $level)]);

        return view('coordinator.activities.students', compact(
            'stage', 'level', 'show', 'students', 'summaries',
            'programs', 'programStats', 'selectedProgram',
            'blocks', 'blockStats', 'selectedBlock', 'allStats', 'scopeStats'
        ) + $this->viewContext($stage));
    }

    /*
    |--------------------------------------------------------------------------
    | Grading one student
    |--------------------------------------------------------------------------
    */

   public function student(Request $request, Student $student)
{
    abort_if($student->archived_at !== null, 404);
    $this->authorizeStudent($student);

    $stage = $this->stage($request);
    $level = $this->level($request, $stage);

    // Wrong stage for this student: send the user to the right tab.
    if (! $student->isOnActivityStage($stage, $level)) {
        $right = $student->active_stage;

        return redirect()->route($this->rp() . '.student', array_filter([
            'student' => $student->id,
            'stage'   => $right,
            'level'   => $right === 'Field Study' ? ($student->current_field_study_level ?? 2) : null,
        ]));
    }

    [$period, $activities, $weeks] = $this->weeksFor($student, $stage, $level);

    // Field Study grade cards
    $fs1 = $fs2 = $fsTotal = null;

    if ($stage === 'Field Study') {
        $fs1 = $student->fieldStudyBreakdown(1);
        $fs2 = $student->fieldStudyBreakdown(2);

                $fsTotal = Student::fieldStudyTotalFrom($fs1['final_grade'] ?? null, $fs2['final_grade'] ?? null)['grade'];
    }

    return view('coordinator.activities.student', [
        'student'    => $student,
        'stage'      => $stage,
        'level'      => $level,
        'period'     => $period,
        'activities' => $activities,
        'weeks'      => $weeks,
        'summary'    => Activity::summaryFor($student, $stage, $level),
        'breakdown'  => $stage === 'Field Study' ? $student->fieldStudyBreakdown($level) : null,
        'locked'     => $this->locked($student, $stage, $level),
        'openWeek'   => (int) $request->query('week', 0),
        'fs1'        => $fs1,
        'fs2'        => $fs2,
        'fsTotal'    => $fsTotal,
    ] + $this->viewContext($stage, $student));
}

    /**
     * Grade ONE slot. Points are a WHOLE number out of THAT activity's maximum.
     * Empty points clears the grade (never zero).
     */
    public function scoreSlot(Request $request, Student $student)
    {
        abort_if($student->archived_at !== null, 404);
        $this->authorizeStudent($student);

        $stage = $this->stage($request);
        $level = $this->level($request, $stage);

        if (! $this->canGrade($stage)) {
            return $this->cannotGrade($stage);
        }

        $this->guardStage($student, $stage, $level);

        $v = $request->validate([
            'activity_id' => ['required', 'exists:activities,id'],
            'week_number' => ['required', 'integer', 'between:1,' . RequirementSchedule::MAX_WEEKS],
            'day_of_week' => ['required', Rule::in([...Deployment::DAYS, RequirementSchedule::ANY_DAY])],
            'points'      => ['nullable', 'integer', 'min:0'],
            'remarks'     => ['nullable', 'string', 'max:1000'],
        ], ['points.integer' => 'Points must be a whole number (no decimals).']);

        $back = fn () => redirect()->route($this->rp() . '.student', array_filter([
            'student' => $student->id, 'stage' => $stage, 'level' => $level, 'week' => $v['week_number'],
        ]));

        if ($this->locked($student, $stage, $level)) {
            return $back()->with('error', 'This stage is already completed. The grades are locked.');
        }

        [, , $weeks] = $this->weeksFor($student, $stage, $level);

        $row = collect($weeks)->flatMap(fn ($w) => $w['rows'])->first(
            fn ($r) => $r['activity']->id === (int) $v['activity_id']
                && $r['week'] === (int) $v['week_number']
                && $r['day'] === $v['day_of_week']
        );

        abort_if($row === null, 422, 'That activity is not scheduled for this student on that week and day.');

        if (! $row['opened']) {
            return $back()->with('error', 'That day is not open yet.');
        }

        $points = $v['points'] ?? null;
        $max    = (int) round((float) $row['activity']->max_points);

        if ($points !== null && (int) $points > $max) {
            return $back()->with('error', "\"{$row['activity']->name}\" has a maximum of {$max} points.");
        }

        $match = [
            'activity_id' => $v['activity_id'], 'student_id' => $student->id,
            'week_number' => $v['week_number'], 'day_of_week' => $v['day_of_week'],
        ];
        $sub      = $row['submission'];
        $scoreBy  = $this->graderFill($request);
        $reviewBy = $this->graderFill($request, true);

        DB::transaction(function () use ($points, $match, $sub, $scoreBy, $reviewBy, $v) {
            if ($points === null) {
                ActivityScore::where($match)->delete();

                if ($sub && $sub->status === ActivitySubmission::STATUS_APPROVED) {
                    $sub->update(['status' => ActivitySubmission::STATUS_PENDING, 'reviewed_at' => null, 'reviewed_by' => null, 'reviewed_by_supervising_teacher_id' => null]);
                }

                return;
            }

            ActivityScore::firstOrNew($match)->fill(array_merge([
                'earned_points' => (int) $points,
                'remarks'       => filled($v['remarks'] ?? null) ? trim($v['remarks']) : null,
                'checked_at'    => now(),
                'checked_by'    => null,
                'checked_by_supervising_teacher_id' => null,
            ], $scoreBy))->save();

            if ($sub && $sub->status !== ActivitySubmission::STATUS_APPROVED) {
                $sub->update(array_merge(['status' => ActivitySubmission::STATUS_APPROVED, 'reviewed_at' => now()], $reviewBy));
            }
        });

        $this->refreshGrades($request, $student, $stage, $level);

        ActivityLog::record('Saved activity grade', 'Activities', "Graded {$stage} activity of {$student->full_name}.", $student);

        return $back()->with('success', $points === null ? 'Grade cleared.' : 'Grade saved.');
    }

    /** Older bulk form: scores[activityId][week][day]. Whole numbers only. */
    public function saveScores(Request $request, Student $student)
    {
        abort_if($student->archived_at !== null, 404);
        $this->authorizeStudent($student);

        $stage = $this->stage($request);
        $level = $this->level($request, $stage);

        if (! $this->canGrade($stage)) {
            return $this->cannotGrade($stage);
        }

        $this->guardStage($student, $stage, $level);

        if ($this->locked($student, $stage, $level)) {
            return back()->with('error', 'This stage is already completed. The points are locked.');
        }

        [, , $weeks] = $this->weeksFor($student, $stage, $level);

        $rows   = collect($weeks)->flatMap(fn ($w) => $w['rows']);
        $errors = [];

        foreach ($rows as $row) {
            $name = "scores.{$row['activity']->id}.{$row['week']}.{$row['day']}";

            if (! $request->has($name) || $request->input($name) === null) {
                continue;
            }

            $v = $request->input($name);

            if (! is_numeric($v) || (float) $v < 0 || floor((float) $v) !== (float) $v) {
                $errors[$name] = 'Enter a whole number, 0 or more.';
            } elseif ((float) $v > (float) $row['activity']->max_points) {
                $errors[$name] = "\"{$row['activity']->name}\" has a maximum of " . (int) $row['activity']->max_points . '.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $scoreBy  = $this->graderFill($request);
        $reviewBy = $this->graderFill($request, true);

        DB::transaction(function () use ($rows, $request, $student, $scoreBy, $reviewBy) {
            foreach ($rows as $row) {
                $a    = $row['activity'];
                $name = "scores.{$a->id}.{$row['week']}.{$row['day']}";

                if (! $request->has($name)) {
                    continue;
                }

                $v     = $request->input($name);
                $match = ['activity_id' => $a->id, 'student_id' => $student->id,
                          'week_number' => $row['week'], 'day_of_week' => $row['day']];
                $sub   = $row['submission'];

                if ($v === null) {
                    ActivityScore::where($match)->delete();

                    if ($sub && $sub->status === ActivitySubmission::STATUS_APPROVED) {
                        $sub->update(['status' => ActivitySubmission::STATUS_PENDING, 'reviewed_at' => null, 'reviewed_by' => null, 'reviewed_by_supervising_teacher_id' => null]);
                    }

                    continue;
                }

                $new   = (int) $v;
                $score = ActivityScore::firstOrNew($match);

                if (! $score->exists || (int) $score->earned_points !== $new) {
                    $score->fill(array_merge(['earned_points' => $new, 'checked_at' => now(), 'checked_by' => null, 'checked_by_supervising_teacher_id' => null], $scoreBy))->save();
                }

                if ($sub && $sub->status !== ActivitySubmission::STATUS_APPROVED) {
                    $sub->update(array_merge(['status' => ActivitySubmission::STATUS_APPROVED, 'reviewed_at' => now()], $reviewBy));
                }
            }
        });

        $this->refreshGrades($request, $student, $stage, $level);

        ActivityLog::record('Saved activity points', 'Activities', "Saved {$stage} activity points of {$student->full_name}.", $student);

        return back()->with('success', 'Points saved.');
    }

    /** Send a file back: the slot's score is cleared and the student must resubmit. */
    public function reject(Request $request, ActivitySubmission $submission)
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:1000']],
            ['remarks.required' => 'Tell the student what to fix.']
        );

        $activity = $submission->activity;
        $student  = $submission->student;

        $this->authorizeStudent($student);

        if (! $this->canGrade($activity->stage)) {
            return $this->cannotGrade($activity->stage);
        }

        if ($this->locked($student, $activity->stage, $activity->level)) {
            return back()->with('error', 'This stage is already completed. Nothing can be changed.');
        }

        if ($submission->status === ActivitySubmission::STATUS_REJECTED) {
            return back()->with('error', 'This file was already sent back. Wait for the student to resubmit it.');
        }

        $reviewBy = $this->graderFill($request, true);

        DB::transaction(function () use ($submission, $data, $reviewBy) {
            ActivityScore::where([
                'activity_id' => $submission->activity_id,
                'student_id'  => $submission->student_id,
                'week_number' => $submission->week_number,
                'day_of_week' => $submission->day_of_week,
            ])->delete();

            $submission->update(array_merge([
                'status'      => ActivitySubmission::STATUS_REJECTED,
                'remarks'     => trim($data['remarks']),
                'reviewed_at' => now(),
                'reviewed_by' => null,
                'reviewed_by_supervising_teacher_id' => null,
            ], $reviewBy));
        });

        $this->refreshGrades($request, $student, $activity->stage, $activity->level);

        return redirect()
            ->route($this->rp() . '.student', array_filter([
                'student' => $student->id, 'stage' => $activity->stage,
                'level' => $activity->level, 'week' => $submission->week_number,
            ]))
            ->with('success', 'File sent back. The student can resubmit it.');
    }

    public function file(Request $request, ActivitySubmission $submission)
    {
        abort_if(empty($submission->file_path), 404, 'No file submitted.');
        $this->authorizeStudent($submission->student);
        abort_unless(Storage::disk('local')->exists($submission->file_path), 404, 'File not found.');

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($submission->file_path, $submission->display_name);
        }

        return Storage::disk('local')->response($submission->file_path, $submission->display_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** An activity for this one student only. */
    public function storeExtra(Request $request, Student $student)
    {
        abort_if($student->archived_at !== null, 404);

        $data = $request->validate(
            array_merge($this->baseRules($request), $this->scheduleRules($request, true)),
            $this->scheduleMessages()
        );

        $rows  = $this->scheduleRows($data, true);
        $stage = $data['stage'];
        $level = $stage === 'Field Study' ? (int) $data['level'] : null;

        $this->guardStage($student, $stage, $level);

        DB::transaction(function () use ($data, $request, $student, $stage, $level, $rows) {
            $activity = Activity::create([
                'stage'           => $stage,
                'level'           => $level,
                'name'            => trim($data['name']),
                'description'     => $data['description'] ?? null,
                'submission_mode' => $data['submission_mode'],
                'max_points'      => $data['max_points'],
                'passing_points'  => $data['passing_points'] ?? $this->passingDefault($data['max_points']),
                'is_required'     => true,
                'is_active'       => true,
                'student_id'      => $student->id,
                'created_by'      => optional($request->user()->coordinator)->id,
            ]);

            $this->syncSchedules($activity, $rows);
        });

        return redirect()
            ->route('coordinator.activities.student', array_filter(['student' => $student->id, 'stage' => $stage, 'level' => $level]))
            ->with('success', 'Activity added for ' . $student->full_name . '. It must be graded before the stage can be passed.');
    }
}
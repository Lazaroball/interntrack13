<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Coordinator\Concerns\BuildsRequirementSchedule;
use App\Models\RequirementDefinition;
use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use App\Models\TermSetting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RequirementDefinitionController extends Controller
{
    use BuildsRequirementSchedule;

    /** Section layout of the definitions page. */
    private const LAYOUT = [
        'field_study_initial'  => ['label' => 'Field Study · Initial Requirements',  'period' => null],
        'field_study_1'        => ['label' => 'Field Study 1',                       'period' => StagePeriod::FIELD_STUDY_1],
        'field_study_2'        => ['label' => 'Field Study 2',                       'period' => StagePeriod::FIELD_STUDY_2],
        'field_study_terminal' => ['label' => 'Field Study · Terminal Requirements', 'period' => null, 'kind' => 'terminal'],
        'internship_initial'   => ['label' => 'Internship · Initial Requirements',   'period' => null],
        'internship'           => ['label' => 'Internship · Ongoing Requirements',   'period' => StagePeriod::INTERNSHIP],
        'internship_terminal'  => ['label' => 'Internship · Terminal Requirements',  'period' => null, 'kind' => 'terminal'],
    ];

    public function index(Request $request)
    {
        $schoolYears = StagePeriod::schoolYearOptions();
        $schoolYear  = $schoolYears->contains($request->query('school_year'))
            ? $request->query('school_year')
            : StagePeriod::currentSchoolYear();

        $periods = StagePeriod::allFor($schoolYear);

        // Only requirements for everyone are listed. Per-student extras are added from the review page.
        $definitions = RequirementDefinition::with('schedules')
            ->everyone()
            ->orderBy('stage')
            ->orderBy('phase')
            ->orderBy('level')
            ->orderBy('semester')
            ->orderByDesc('is_required')
            ->orderBy('name')
            ->get();

        $warnings = [];

        foreach ($definitions as $definition) {
            $period = $definition->is_ongoing ? $periods->get($definition->period_key) : null;

            if ($found = $this->scheduleWarnings($definition, $period)) {
                $warnings[$definition->id] = $found;
            }
        }

        $groups = collect(self::LAYOUT)->map(fn ($group, $key) => [
            'key'         => $key,
            'locked'      => $this->sectionLocked($key),
            'label'       => $group['label'],
            'kind'        => $group['kind'] ?? null,
            'period'      => $group['period'] ? $periods->get($group['period']) : null,
            'notes'       => $group['period'] ? $this->periodNotes($periods->get($group['period'])) : [],
            'definitions' => $definitions->where('section_key', $key)->values(),
        ]);

        $studentExtraCount = RequirementDefinition::whereNotNull('student_id')->count();

        return view(
            'coordinator.requirements.definitions.index',
            compact('groups', 'periods', 'schoolYear', 'schoolYears', 'studentExtraCount', 'warnings') + [
                'termStage'     => TermSetting::stage(),
                'termStartedAt' => TermSetting::startedAt(),
            ]
        );
    }

    public function create()
    {
        return view('coordinator.requirements.definitions.create', $this->formData());
    }

    public function store(Request $request)
    {
        [$attributes, $scheduleRows] = $this->validated($request);

        if (RequirementDefinition::phaseLocked($attributes['stage'], $attributes['phase'])) {
            return back()->withInput()->withErrors([
                'phase' => $this->lockMessage($attributes['stage'], $attributes['phase']),
            ]);
        }

        DB::transaction(function () use ($attributes, $scheduleRows) {
            $definition = RequirementDefinition::create([
                ...$attributes,
                'student_id' => null,
                'created_by' => optional(auth()->user()->coordinator)->id,
            ]);

            $this->syncSchedules($definition, $scheduleRows);
        });

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('success', 'Requirement created successfully.');
    }

    public function edit(RequirementDefinition $definition)
    {
        if ($blocked = $this->blockIfLocked($definition)) {
            return $blocked;
        }

        $definition->load('schedules');

        $period = $definition->is_ongoing
            ? StagePeriod::allFor(StagePeriod::currentSchoolYear())
                ->get(StagePeriod::keyFor($definition->stage, $definition->level))
            : null;

        return view(
            'coordinator.requirements.definitions.edit',
            [
                'definition' => $definition,
                'rangesInit' => $this->rangesFor($definition, $period),
            ] + $this->formData()
        );
    }

    public function update(Request $request, RequirementDefinition $definition)
    {
        if ($blocked = $this->blockIfLocked($definition)) {
            return $blocked;
        }

        [$attributes, $scheduleRows] = $this->validated($request);

        // Moving it into a locked stage + phase is the same as adding one there.
        if (RequirementDefinition::phaseLocked($attributes['stage'], $attributes['phase'])) {
            return back()->withInput()->withErrors([
                'phase' => $this->lockMessage($attributes['stage'], $attributes['phase']),
            ]);
        }

        // Changing to or from "terminal" would orphan files students already submitted.
        if ($definition->phase !== $attributes['phase']
            && ($definition->phase === 'terminal' || $attributes['phase'] === 'terminal')
            && $definition->submissions()->exists()) {
            return back()->withInput()->withErrors([
                'phase' => 'Students already submitted files for this requirement, so its phase cannot be changed to or from Terminal. Add a new requirement instead.',
            ]);
        }

        // Existing files are stored under real weekdays (per_day) or "any" (per_week).
        // Switching the mode would orphan them.
        if ($definition->submission_mode !== $attributes['submission_mode'] && $definition->submissions()->exists()) {
            return back()->withInput()->withErrors([
                'submission_mode' => 'Students already submitted files for this requirement, so its submission mode cannot be changed. Add a new requirement instead.',
            ]);
        }

        DB::transaction(function () use ($definition, $attributes, $scheduleRows) {
            $definition->update($attributes);

            $this->syncSchedules($definition, $scheduleRows);
        });

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('success', 'Requirement updated successfully.');
    }

    public function toggleActive(RequirementDefinition $definition)
    {
        if ($blocked = $this->blockIfLocked($definition)) {
            return $blocked;
        }

        $definition->update([
            'is_active' => ! $definition->is_active,
        ]);

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('success', 'Requirement status updated.');
    }

    /** Reopen one terminal requirement for everyone until a chosen date. */
    public function reopenTerminal(Request $request, RequirementDefinition $definition)
    {
        abort_unless($definition->is_terminal, 404);

        $data = $request->validate([
            'reopened_until' => ['required', 'date', 'after_or_equal:today'],
        ]);

        if (! $definition->hasTerminalDates()) {
            return back()->with('error', "Set the dates for \"{$definition->name}\" first.");
        }

        $definition->update(['reopened_until' => $data['reopened_until']]);

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('success', "\"{$definition->name}\" is open for submissions until " . $definition->reopened_until->format('M d, Y') . '.');
    }

    /** End the reopening right away. */
    public function closeTerminal(RequirementDefinition $definition)
    {
        abort_unless($definition->is_terminal, 404);

        $definition->update(['reopened_until' => null]);

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('success', 'Reopening ended.');
    }

    public function destroy(RequirementDefinition $definition)
    {
        if ($blocked = $this->blockIfLocked($definition)) {
            return $blocked;
        }

        $definition->delete(); // schedules are removed by the foreign key cascade

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('success', 'Requirement deleted.');
    }

    /*
    |--------------------------------------------------------------------------
    | Stage dates (one per stage per school year, same for everyone)
    |--------------------------------------------------------------------------
    */

    /**
     * Save start / end dates for Field Study 1, Field Study 2 and Internship.
     * A blank start date removes the row: Field Study 1 falls back to
     * September 1, the others become "not set" (hidden from students).
     * The weeks of a stage follow its start and end dates. A blank end date
     * falls back to DEFAULT_WEEKS weeks after the start (older data).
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

        foreach (StagePeriod::KEYS as $key) {
            $row   = $data['periods'][$key] ?? null;
            $start = $row['start_date'] ?? null;
            $end   = $row['end_date'] ?? null;

            if ($row === null) {
                continue;
            }

            $label = StagePeriod::LABELS[$key];

            if ($end && ! $start) {
                $errors["periods.{$key}.start_date"] = "Set a start date for {$label} before setting an end date.";
            } elseif ($start && $end && $end < $start) {
                $errors["periods.{$key}.end_date"] = "The {$label} end date must be on or after its start date.";
            } elseif ($start && $end) {
                $weeks = (int) floor(
                    Carbon::parse($start)->startOfDay()
                        ->diffInDays(Carbon::parse($end)->startOfDay(), false) / 7
                ) + 1;

                if ($weeks > RequirementSchedule::MAX_WEEKS) {
                    $errors["periods.{$key}.end_date"] = "The {$label} dates cover {$weeks} weeks. The most supported is "
                        . RequirementSchedule::MAX_WEEKS . ' weeks (one year).';
                }
            }
        }

        // Dates must stay inside the admin's Field Study / Internship dates (unchanged old dates are only flagged).
        foreach (StagePeriod::KEYS as $key) {
            $row = $data['periods'][$key] ?? null;

            if ($row === null || isset($errors["periods.{$key}.start_date"]) || isset($errors["periods.{$key}.end_date"])) {
                continue;
            }

            $existing = StagePeriod::resolve($data['school_year'], $key);

            if ($message = \App\Models\TermWindow::limitError($data['school_year'], $key, $row['start_date'] ?? null, $row['end_date'] ?? null, $existing)) {
                $errors["periods.{$key}.start_date"] = $message;
            }
        }

        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        DB::transaction(function () use ($data) {
            foreach (StagePeriod::KEYS as $key) {
                if (! array_key_exists($key, $data['periods'])) {
                    continue;
                }

                $start = $data['periods'][$key]['start_date'] ?? null;
                $end   = $data['periods'][$key]['end_date'] ?? null;

                $match = ['school_year' => $data['school_year'], 'stage_key' => $key];

                if (! $start) {
                    StagePeriod::where($match)->delete();
                    continue;
                }

                // reopened_until is left alone on purpose.
                StagePeriod::updateOrCreate($match, [
                    'start_date' => $start,
                    'end_date'   => $end ?: null,
                ]);
            }
        });

        return redirect()
            ->route('coordinator.requirements.definitions.index', ['school_year' => $data['school_year']])
            ->with('success', 'Stage dates saved.');
    }

    /** Reopen a stage for everyone until a chosen date. */
    public function reopenPeriod(Request $request)
    {
        $data = $request->validate([
            'school_year'    => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'stage_key'      => ['required', Rule::in(StagePeriod::KEYS)],
            'reopened_until' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $period = StagePeriod::resolve($data['school_year'], $data['stage_key']);

        if (! $period->isConfigured()) {
            return back()->with('error', "Set a start date for {$period->label()} first.");
        }

        if ($message = \App\Models\TermWindow::reopenError($data['school_year'], $data['stage_key'], $data['reopened_until'])) {
            return back()->with('error', $message);
        }

        $period->reopened_until = $data['reopened_until'];
        $period->save();

        return redirect()
            ->route('coordinator.requirements.definitions.index', ['school_year' => $data['school_year']])
            ->with('success', "{$period->label()} is open for submissions until " . $period->reopened_until->format('M d, Y') . '.');
    }

    /** Close a reopened stage again right away. */
    public function closeReopened(Request $request)
    {
        $data = $request->validate([
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'stage_key'   => ['required', Rule::in(StagePeriod::KEYS)],
        ]);

        StagePeriod::where('school_year', $data['school_year'])
            ->where('stage_key', $data['stage_key'])
            ->update(['reopened_until' => null]);

        return redirect()
            ->route('coordinator.requirements.definitions.index', ['school_year' => $data['school_year']])
            ->with('success', 'Reopening ended.');
    }

    /*
    |--------------------------------------------------------------------------
    | Lock: Initial and Terminal close once a student uploads in this semester
    |--------------------------------------------------------------------------
    */

    /** Section key of the definitions page -> locked? (ongoing sections never lock) */
    private function sectionLocked(string $key): bool
    {
        return match ($key) {
            'field_study_initial'  => RequirementDefinition::phaseLocked('Field Study', 'initial'),
            'field_study_terminal' => RequirementDefinition::phaseLocked('Field Study', 'terminal'),
            'internship_initial'   => RequirementDefinition::phaseLocked('Internship', 'initial'),
            'internship_terminal'  => RequirementDefinition::phaseLocked('Internship', 'terminal'),
            default                => false,
        };
    }

    private function lockMessage(string $stage, ?string $phase): string
    {
        $label = ($phase === 'terminal' ? 'Terminal' : 'Initial');

        return "{$stage} {$label} requirements are locked because a student already uploaded a file this semester. "
            . 'They open again when the admin starts the next semester.';
    }

    /** Redirect back to the list when this requirement can no longer be changed. */
    private function blockIfLocked(RequirementDefinition $definition)
    {
        if (! $definition->is_locked) {
            return null;
        }

        return redirect()
            ->route('coordinator.requirements.definitions.index')
            ->with('error', $this->lockMessage($definition->stage, $definition->phase));
    }

    /*
    |--------------------------------------------------------------------------
    | Shared by store() and update()
    |--------------------------------------------------------------------------
    */

    /**
     * - "level" (Field Study 1 or 2) only applies to Field Study ongoing requirements.
     * - The week ranges, days and submission mode only apply to ongoing requirements.
     * - start_date / end_date only apply to terminal requirements.
     *
     * @return array{0: array, 1: array<int, array{week_number: ?int, day_of_week: string}>}
     */
    private function validated(Request $request): array
    {
        $isOngoing  = $request->input('phase') === 'ongoing';
        $isTerminal = $request->input('phase') === 'terminal';
        $needsLevel = $request->input('stage') === 'Field Study' && $isOngoing;

        $validated = $request->validate(array_merge([
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'stage'       => ['required', 'in:Field Study,Internship'],
            'phase'       => ['required', 'in:initial,ongoing,terminal'],
            'level'       => [Rule::requiredIf($needsLevel), 'nullable', 'integer', 'in:1,2'],
            'semester'    => ['required', 'string', 'in:1st Semester,2nd Semester,Summer'],
            'is_required' => ['required', 'boolean'],
            'gender'      => ['nullable', Rule::in(RequirementDefinition::GENDERS)],
            'is_active'   => ['required', 'boolean'],
            'start_date'  => [Rule::requiredIf($isTerminal), 'nullable', 'date'],
            'end_date'    => [  Rule::requiredIf($isTerminal), 'nullable', 'date',Rule::when($isTerminal, 'after_or_equal:start_date'),],
   
    

   
   
        ], $this->scheduleRules($request, $isOngoing)), [
            'level.required'          => 'Choose Field Study 1 or Field Study 2 for an ongoing Field Study requirement.',
            'start_date.required'     => 'Set the date this requirement opens.',
            'end_date.required'       => 'Set the deadline.',
            'end_date.after_or_equal' => 'The deadline must be on or after the start date.',
        ] + $this->scheduleMessages());

        $scheduleRows = $this->scheduleRows($validated, $isOngoing);

        // Blank = everyone.
        $validated['gender'] = ($validated['gender'] ?? null) ?: null;

        if (! $needsLevel) {
            $validated['level'] = null;
        }

        // Dates belong to terminal requirements only. reopened_until is left out of the
        // terminal case on purpose, so editing a requirement does not wipe a reopen.
        if (! $isTerminal) {
            $validated['start_date']     = null;
            $validated['end_date']       = null;
            $validated['reopened_until'] = null;
        }

        $validated['submission_mode'] = $isOngoing
            ? $validated['submission_mode']
            : RequirementSchedule::MODE_PER_DAY;

        return [$this->withoutScheduleInput($validated), $scheduleRows];
    }

    /** The week dropdown options of each stage (current school year stage dates). */
    private function formData(): array
    {
        $limits = StagePeriod::allFor(StagePeriod::currentSchoolYear())->map(fn (StagePeriod $p) => [
            'label' => $p->label(),
            'weeks' => $p->weekOptions(),
        ])->all();

        // Which phases can no longer get new requirements, per stage (greyed out in the Phase dropdown).
        $phaseLocks = [];

        foreach (['Field Study', 'Internship'] as $stage) {
            foreach (RequirementDefinition::LOCKABLE_PHASES as $phase) {
                $phaseLocks[$stage][$phase] = RequirementDefinition::phaseLocked($stage, $phase);
            }
        }

        return ['periodLimits' => $limits, 'phaseLocks' => $phaseLocks];
    }

    /**
     * Rebuild the ranges shown when editing, from the saved schedule rows.
     * Consecutive weeks with the same days are merged into one range.
     *
     * @return array<int, array{from: int, to: int, days: array<int, string>}>
     */
    private function rangesFor(RequirementDefinition $definition, ?StagePeriod $period): array
    {
        if ($period === null || ! $period->isConfigured() || $definition->schedules->isEmpty()) {
            return [];
        }

        $last   = min($period->lastWeek() ?? 1, RequirementSchedule::MAX_WEEKS);
        $byWeek = [];

        foreach ($definition->schedules as $row) {
            $weeks = $row->week_number === null ? range(1, $last) : [(int) $row->week_number];

            foreach ($weeks as $week) {
                if ($week > $last) {
                    continue; // already flagged by the warnings on the list page
                }

                $byWeek[$week] ??= [];

                if ($row->day_of_week !== RequirementSchedule::ANY_DAY) {
                    $byWeek[$week][] = $row->day_of_week;
                }
            }
        }

        ksort($byWeek);

        $ranges = [];

        foreach ($byWeek as $week => $days) {
            $days = array_values(array_filter(
                RequirementSchedule::DAYS,
                fn ($d) => in_array($d, $days, true)
            ));

            $lastRange = count($ranges) - 1;

            if ($lastRange >= 0 && $ranges[$lastRange]['to'] === $week - 1 && $ranges[$lastRange]['days'] === $days) {
                $ranges[$lastRange]['to'] = $week;

                continue;
            }

            $ranges[] = ['from' => $week, 'to' => $week, 'days' => $days];
        }

        foreach ($ranges as $i => $range) {
            if ($range['days'] === []) {
                $ranges[$i]['days'] = RequirementSchedule::DEFAULT_DAYS;
            }
        }

        return $ranges;
    }

    /*
    |--------------------------------------------------------------------------
    | Warnings (shown on the definitions page)
    |--------------------------------------------------------------------------
    */

    /** Notes about the stage dates themselves: missing end date. */
    private function periodNotes(StagePeriod $period): array
    {
        if (! $period->isConfigured()) {
            return [];
        }

        $notes = [];
        $label = $period->label();

        if (! $period->hasEndDate()) {
            $notes[] = "No end date is set for {$label}, so it closes " . RequirementSchedule::DEFAULT_WEEKS
                . " weeks after the start ({$period->endDate()->format('M d, Y')}). "
                . 'Set an end date so the weeks match your real calendar.';
        }

        return $notes;
    }

    /** Scheduled weeks and days that students can never see for this definition. */
    private function scheduleWarnings(RequirementDefinition $definition, ?StagePeriod $period): array
    {
        if ($period === null || ! $period->isConfigured()) {
            return [];
        }

        $last      = $period->lastWeek();
        $scheduled = $definition->schedules->whereNotNull('week_number');
        $warnings  = [];

        $outside = $scheduled->pluck('week_number')->unique()->sort()->filter(fn ($w) => $w > $last)->values();

        if ($outside->isNotEmpty()) {
            $warnings[] = ($outside->count() === 1 ? 'Week ' : 'Weeks ') . $outside->implode(', ')
                . ' ' . ($outside->count() === 1 ? 'is' : 'are') . " after the {$period->label()} end date "
                . "({$period->endDate()->format('M d, Y')}), so students will not see "
                . ($outside->count() === 1 ? 'it.' : 'them.');
        }

        $skipped = [];

        foreach ($scheduled->where('week_number', '<=', $last) as $row) {
            if ($row->day_of_week === RequirementSchedule::ANY_DAY) {
                continue;
            }

            $date = $period->slotDate($row->week_number, $row->day_of_week);

            if ($date && ! $period->containsDate($date)) {
                $skipped[] = "Week {$row->week_number} " . ucfirst(substr($row->day_of_week, 0, 3));
            }
        }

        if ($skipped) {
            $warnings[] = 'Outside the stage dates and hidden: ' . implode(', ', $skipped) . '.';
        }

        return $warnings;
    }
}
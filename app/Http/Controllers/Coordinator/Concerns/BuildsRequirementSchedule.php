<?php

namespace App\Http\Controllers\Coordinator\Concerns;

use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shared schedule validation + row building for Requirements and Activities.
 * The coordinator picks a From week, a To week and (per_day only) the days.
 */
trait BuildsRequirementSchedule
{
    /** Which stage dates the weeks come from. Activities override this. */
    protected function periodFor(string $schoolYear, string $key): StagePeriod
    {
        return StagePeriod::resolve($schoolYear, $key);
    }

    /** Name of the page where the stage dates are set (used in error messages). */
    protected function scheduleDatesPage(): string
    {
        return 'Requirement Definitions';
    }

    protected function scheduleRules(Request $request, bool $isOngoing): array
    {
        return [
            'submission_mode'  => [Rule::requiredIf($isOngoing), 'nullable', Rule::in(RequirementSchedule::MODES)],
            'ranges'           => [Rule::requiredIf($isOngoing), 'nullable', 'array', 'min:1'],
            'ranges.*.from'    => [Rule::requiredIf($isOngoing), 'nullable', 'integer', 'min:1', 'max:' . RequirementSchedule::MAX_WEEKS],
            'ranges.*.to'      => [Rule::requiredIf($isOngoing), 'nullable', 'integer', 'min:1', 'max:' . RequirementSchedule::MAX_WEEKS],
            'ranges.*.days'    => ['nullable', 'array'],
            'ranges.*.days.*'  => [Rule::in(RequirementSchedule::DAYS)],
            'school_year'      => ['nullable', 'regex:/^\d{4}-\d{4}$/'],
        ];
    }

    protected function scheduleMessages(): array
    {
        return [
            'submission_mode.required' => 'Choose how students submit this.',
            'ranges.required'          => 'Choose the weeks.',
            'ranges.min'               => 'Choose the weeks.',
            'ranges.*.from.required'   => 'Choose a "From week".',
            'ranges.*.to.required'     => 'Choose a "To week".',
        ];
    }

    /**
     * Turns the ranges into schedule rows.
     *   per_week -> day is always the string "any", one row per week in the range.
     *   per_day  -> one row per chosen day, only for dates inside the stage dates.
     * A range covering every week of the stage is stored as "every week" (week_number NULL).
     *
     * @return array<int, array{week_number: ?int, day_of_week: string}>
     */
    protected function scheduleRows(array $v, bool $isOngoing): array
    {
        if (! $isOngoing) {
            return [];
        }

        $perWeek = ($v['submission_mode'] ?? null) === RequirementSchedule::MODE_PER_WEEK;
        $level   = isset($v['level']) ? (int) $v['level'] : null;

        $period = $this->periodFor(
            $v['school_year'] ?? StagePeriod::currentSchoolYear(),
            StagePeriod::keyFor($v['stage'], $level)
        );
        $label = $period->label();

        if (! $period->isConfigured()) {
            throw ValidationException::withMessages([
                'ranges' => "Set the {$label} dates on the {$this->scheduleDatesPage()} page first.",
            ]);
        }

        $last = min($period->lastWeek() ?? 1, RequirementSchedule::MAX_WEEKS);
        $rows = [];

        foreach ((array) ($v['ranges'] ?? []) as $range) {
            $from = (int) ($range['from'] ?? 0);
            $to   = (int) ($range['to'] ?? 0);

            if ($from < 1 || $to < $from) {
                throw ValidationException::withMessages([
                    'ranges' => '"To week" must be the same as or after "From week".',
                ]);
            }

            if ($to > $last) {
                throw ValidationException::withMessages([
                    'ranges' => "{$label} only runs up to Week {$last}. Week {$to} is after its end date.",
                ]);
            }

            $days = $perWeek
                ? [RequirementSchedule::ANY_DAY]
                : array_values(array_filter(
                    RequirementSchedule::DAYS,
                    fn ($d) => in_array($d, (array) ($range['days'] ?? []), true)
                ));

            if ($days === []) {
                throw ValidationException::withMessages([
                    'ranges' => 'Pick at least one day.',
                ]);
            }

            // Whole stage: store as "every week" so it follows the stage dates.
            if ($from === 1 && $to === $last) {
                foreach ($days as $day) {
                    $rows["|{$day}"] = ['week_number' => null, 'day_of_week' => $day];
                }

                continue;
            }

            for ($n = $from; $n <= $to; $n++) {
                foreach ($days as $day) {
                    if (! $perWeek) {
                        $date = $period->slotDate($n, $day);

                        if (! $date || ! $period->containsDate($date)) {
                            continue;
                        }
                    }

                    $rows["{$n}|{$day}"] = ['week_number' => $n, 'day_of_week' => $day];
                }
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'ranges' => 'None of the chosen days fall inside the stage dates.',
            ]);
        }

        return array_values($rows);
    }

    protected function withoutScheduleInput(array $validated): array
    {
        unset($validated['ranges'], $validated['school_year']);

        return $validated;
    }

    /** Replace the requirement's schedule. An initial requirement ends up with none. */
    protected function syncSchedules(Model $definition, array $rows): void
    {
        $definition->schedules()->delete();

        if ($rows) {
            $definition->schedules()->createMany($rows);
        }
    }
}
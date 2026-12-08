<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Admin dates for one stage of one school year.
 *
 *  - The current stage (and the stage student lists are imported into) follows these dates.
 *  - Coordinator stage dates (Requirements and Activities) must sit inside them.
 *  - GRACE_DAYS after the end date the stage closes: students who finished it are archived.
 */
class TermWindow extends Model
{
    public const GRACE_DAYS = 7;

    public const STAGES = ['Field Study', 'Internship'];

    protected $fillable = ['school_year', 'stage', 'start_date', 'end_date', 'closed_at', 'updated_by'];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
        'closed_at'  => 'datetime',
    ];

    /** Both stages of a school year, keyed by stage ('Field Study' / 'Internship'); missing ones are absent. */
    public static function forYear(string $schoolYear): Collection
    {
        return static::where('school_year', $schoolYear)->get()->keyBy('stage');
    }

    /** Field Study 1 and 2 share the Field Study window. */
    public static function stageForKey(string $stageKey): string
    {
        return $stageKey === StagePeriod::INTERNSHIP ? 'Internship' : 'Field Study';
    }

    public static function forStageKey(string $schoolYear, string $stageKey): ?self
    {
        return static::forYear($schoolYear)->get(static::stageForKey($stageKey));
    }

    /** The last day students can still be reopened: end date plus the grace week. */
    public function graceEnd(): Carbon
    {
        return $this->end_date->copy()->addDays(self::GRACE_DAYS);
    }

    /** upcoming | running | closing (ended, inside the grace week) | closed */
    public function state(): string
    {
        $today = Carbon::today();

        return match (true) {
            $today->lt($this->start_date)          => 'upcoming',
            $today->lte($this->end_date)           => 'running',
            $today->lte($this->graceEnd())         => 'closing',
            default                                => 'closed',
        };
    }

    /**
     * The window that decides "now": the one running today, else the next one that starts,
     * else the latest one that ended. Null when the admin has set no dates for this school year.
     */
    public static function current(?string $schoolYear = null): ?self
    {
        $windows = static::forYear($schoolYear ?? StagePeriod::currentSchoolYear())->sortBy('start_date')->values();

        if ($windows->isEmpty()) {
            return null;
        }

        $today = Carbon::today();

        return $windows->first(fn ($w) => $today->between($w->start_date, $w->end_date))
            ?? $windows->first(fn ($w) => $w->start_date->gt($today))
            ?? $windows->last();
    }

    /**
     * Why a coordinator date is not allowed, or null. Only dates that CHANGED are checked,
     * so dates the coordinator set earlier that now sit outside the window are flagged, not rejected.
     */
    public static function limitError(string $schoolYear, string $stageKey, ?string $start, ?string $end, ?StagePeriod $existing = null): ?string
    {
        if (! $start) {
            return null;   // clearing a date is always fine
        }

        $unchanged = $existing && $existing->exists
            && $existing->start_date?->format('Y-m-d') === $start
            && ($existing->end_date?->format('Y-m-d') ?? null) === ($end ?: null);

        if ($unchanged) {
            return null;
        }

        $stage  = static::stageForKey($stageKey);
        $window = static::forStageKey($schoolYear, $stageKey);

        if (! $window) {
            return "The admin has not set the {$stage} dates for {$schoolYear} yet. Ask the admin first.";
        }

        $from = $window->start_date;
        $to   = $window->end_date;

        if (Carbon::parse($start)->lt($from) || Carbon::parse($start)->gt($to)
            || ($end && (Carbon::parse($end)->gt($to) || Carbon::parse($end)->lt($from)))) {
            return "{$stage} dates must be inside the admin's dates: {$from->format('M d, Y')} to {$to->format('M d, Y')}.";
        }

        return null;
    }

    /** A reopening can last until the grace week ends, no longer. */
    public static function reopenError(string $schoolYear, string $stageKey, string $until): ?string
    {
        $window = static::forStageKey($schoolYear, $stageKey);

        if (! $window) {
            return 'The admin has not set the ' . static::stageForKey($stageKey) . " dates for {$schoolYear} yet.";
        }

        if (Carbon::parse($until)->gt($window->graceEnd())) {
            return 'You can reopen only until ' . $window->graceEnd()->format('M d, Y')
                . ' (one week after the admin\'s end date). Ask the admin to extend the end date for more time.';
        }

        return null;
    }

    /** Messages for periods that already sit outside the admin's dates. */
    public static function flagsFor(string $schoolYear, iterable $periods): array
    {
        $flags = [];

        foreach ($periods as $key => $period) {
            if (! $period->start_date) {
                continue;
            }

            $window = static::forStageKey($schoolYear, $key);
            $label  = $period->label();

            if (! $window) {
                $flags[] = "{$label}: the admin has not set the " . static::stageForKey($key) . ' dates yet.';
                continue;
            }

            $end = $period->endDate();

            if ($period->start_date->lt($window->start_date) || ($end && $end->gt($window->end_date))) {
                $flags[] = "{$label} dates ({$period->start_date->format('M d')} to " . ($end?->format('M d') ?? '?')
                    . ") are outside the admin's dates ({$window->start_date->format('M d')} to {$window->end_date->format('M d')}). Please fix them.";
            }
        }

        return $flags;
    }
}

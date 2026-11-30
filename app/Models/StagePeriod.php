<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class StagePeriod extends Model
{
    public const FIELD_STUDY_1 = 'field_study_1';
    public const FIELD_STUDY_2 = 'field_study_2';
    public const INTERNSHIP    = 'internship';

    public const KEYS = [self::FIELD_STUDY_1, self::FIELD_STUDY_2, self::INTERNSHIP];

    public const LABELS = [
        self::FIELD_STUDY_1 => 'Field Study 1',
        self::FIELD_STUDY_2 => 'Field Study 2',
        self::INTERNSHIP    => 'Internship',
    ];

    protected $fillable = ['school_year', 'stage_key', 'start_date', 'end_date', 'reopened_until'];

    protected $casts = [
        'start_date'     => 'date',
        'end_date'       => 'date',
        'reopened_until' => 'date',
    ];

    /*
    |--------------------------------------------------------------------------
    | School year helpers (June to May)
    |--------------------------------------------------------------------------
    */

    public static function schoolYearFor(?Carbon $date = null): string
    {
        $date ??= Carbon::today();
        $first = $date->month >= 6 ? $date->year : $date->year - 1;

        return $first . '-' . ($first + 1);
    }

    public static function currentSchoolYear(): string
    {
        return self::schoolYearFor(Carbon::today());
    }

    /** Every school year that has dates or deployments, plus this one and the next. */
    public static function schoolYearOptions(): Collection
    {
        $current = self::currentSchoolYear();
        $first   = (int) substr($current, 0, 4);

        return collect([$current, ($first + 1) . '-' . ($first + 2)])
            ->merge(static::query()->distinct()->pluck('school_year'))
            ->merge(Deployment::query()->whereNotNull('school_year')->distinct()->pluck('school_year'))
            ->unique()
            ->sortDesc()
            ->values();
    }

    public static function keyFor(string $stage, ?int $level): string
    {
        if ($stage === 'Internship') {
            return self::INTERNSHIP;
        }

        return (int) $level === 2 ? self::FIELD_STUDY_2 : self::FIELD_STUDY_1;
    }

    /*
    |--------------------------------------------------------------------------
    | Loading
    |--------------------------------------------------------------------------
    */

    /** All three periods of a school year, keyed by stage_key. Missing ones get defaults. */
    public static function allFor(string $schoolYear): Collection
    {
        $rows = static::where('school_year', $schoolYear)->get()->keyBy('stage_key');

        return collect(self::KEYS)->mapWithKeys(
            fn ($key) => [$key => $rows->get($key) ?? self::blank($schoolYear, $key)]
        );
    }

    public static function resolve(string $schoolYear, string $key): self
    {
        return self::allFor($schoolYear)->get($key);
    }

    /** Unsaved period. Field Study 1 defaults to September 1; the others stay unset. */
    private static function blank(string $schoolYear, string $key): self
    {
        $period = new static(['school_year' => $schoolYear, 'stage_key' => $key]);

        if ($key === self::FIELD_STUDY_1) {
            $period->start_date = Carbon::create((int) substr($schoolYear, 0, 4), 9, 1)->startOfDay();
        }

        return $period;
    }

    /*
    |--------------------------------------------------------------------------
    | State
    |--------------------------------------------------------------------------
    */

    public function label(): string
    {
        return self::LABELS[$this->stage_key] ?? $this->stage_key;
    }

    public function isConfigured(): bool
    {
        return $this->start_date !== null;
    }

    /** True while the Field Study 1 date is still the September 1 default. */
    public function isDefaultDate(): bool
    {
        return ! $this->exists && $this->stage_key === self::FIELD_STUDY_1;
    }

    /** True when the coordinator set a real end date. */
    public function hasEndDate(): bool
    {
        return $this->end_date !== null;
    }

    /**
     * The coordinator's end date. Only when it is blank do we fall back to
     * DEFAULT_WEEKS weeks after the start date (legacy rows).
     */
    public function endDate(): ?Carbon
    {
        if ($this->end_date) {
            return $this->end_date->copy();
        }

        return $this->start_date
            ? $this->start_date->copy()->addWeeks(RequirementSchedule::DEFAULT_WEEKS)->subDay()
            : null;
    }

    public function hasStarted(): bool
    {
        return $this->isConfigured() && $this->start_date->lte(Carbon::today());
    }

    public function isEnded(): bool
    {
        $end = $this->endDate();

        return $end !== null && Carbon::today()->gt($end);
    }

    public function isReopened(): bool
    {
        return $this->reopened_until !== null && Carbon::today()->lte($this->reopened_until);
    }

    /** not_set | upcoming | open | reopened | closed */
    public function state(): string
    {
        if (! $this->isConfigured()) {
            return 'not_set';
        }

        if (! $this->hasStarted()) {
            return 'upcoming';
        }

        if ($this->isEnded()) {
            return $this->isReopened() ? 'reopened' : 'closed';
        }

        return 'open';
    }

    /** Null when students may submit, otherwise the reason they can't. */
    public function submissionBlockReason(): ?string
    {
        $label = $this->label();

        return match ($this->state()) {
            'not_set'  => "The coordinator has not set the start date for {$label} yet.",
            'upcoming' => "{$label} opens on {$this->start_date->format('M d, Y')}.",
            'closed'   => "{$label} submissions are closed. Ask your coordinator to reopen them.",
            default    => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Slot rules: a day (or a whole week) is open only while it is happening.
    | Past slots stay locked unless the coordinator reopened the period, or
    | the file was sent back ($allowLate = true).
    |--------------------------------------------------------------------------
    */

    /** Null when a student may submit for this day. */
    public function daySubmissionReason(?Carbon $date, bool $allowLate = false): ?string
    {
        if (! $date || ! $this->containsDate($date)) {
            return 'That week or day is not open yet.';
        }

        $today = Carbon::today();

        if ($date->gt($today)) {
            return 'That day is not open yet.';
        }

        if ($date->lt($today) && ! $allowLate && ! $this->isReopened()) {
            return 'That day has passed, so it is locked. Ask your coordinator to reopen it.';
        }

        return null;
    }

    /** Same for a whole-week slot: open only during that week. */
    public function weekSubmissionReason(int $week, bool $allowLate = false): ?string
    {
        $start = $this->weekStart($week);
        $end   = $this->endDate();

        if (! $start || ! $end || ! $this->containsWeek($week)) {
            return 'That week is not open yet.';
        }

        $today = Carbon::today();

        if ($start->gt($today)) {
            return 'That week is not open yet.';
        }

        $last = $start->copy()->addDays(6);

        if ($last->gt($end)) {
            $last = $end->copy()->startOfDay();
        }

        if ($last->lt($today) && ! $allowLate && ! $this->isReopened()) {
            return 'That week has passed, so it is locked. Ask your coordinator to reopen it.';
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Calendar math: Week 1 starts ON the stage start date, every week is 7 days.
    |--------------------------------------------------------------------------
    */

    public function weekStart(int $week): ?Carbon
    {
        if (! $this->isConfigured()) {
            return null;
        }

        return $this->start_date->copy()->startOfDay()->addWeeks($week - 1);
    }

    /**
     * The date inside that 7-day week that falls on the given weekday.
     * Every weekday appears exactly once per week.
     */
    public function slotDate(int $week, string $day): ?Carbon
    {
        $weekStart = $this->weekStart($week);
        $index     = array_search($day, Deployment::DAYS, true);

        if ($weekStart === null || $index === false) {
            return null;
        }

        $offset = ($index - ($weekStart->dayOfWeekIso - 1) + 7) % 7;

        return $weekStart->addDays($offset);
    }

    public function containsDate(Carbon $date): bool
    {
        $end = $this->endDate();

        return $this->isConfigured()
            && $end !== null
            && $date->gte($this->start_date)
            && $date->lte($end);
    }

    /** Does any part of this week fall inside the stage dates? */
    public function containsWeek(int $week): bool
    {
        $start = $this->weekStart($week);
        $end   = $this->endDate();

        return $start !== null
            && $end !== null
            && $start->lte($end);
    }

    /** Number of the last week that starts on or before the end date. This is the week count. */
    public function lastWeek(): ?int
    {
        $first = $this->weekStart(1);
        $end   = $this->endDate();

        if ($first === null || $end === null) {
            return null;
        }

        return (int) floor($first->diffInDays($end->copy()->startOfDay(), false) / 7) + 1;
    }

    /**
     * Dropdown options: [['n' => 1, 'label' => 'Week 1 · Nov 2 – Nov 8'], ...].
     * The last week is clipped to the end date.
     */
    public function weekOptions(): array
    {
        $last = $this->lastWeek();
        $end  = $this->endDate();

        if (! $last || ! $end) {
            return [];
        }

        $options = [];

        for ($n = 1; $n <= min($last, RequirementSchedule::MAX_WEEKS); $n++) {
            $start = $this->weekStart($n);
            $stop  = $start->copy()->addDays(6);

            if ($stop->gt($end)) {
                $stop = $end->copy()->startOfDay();
            }

            $range = $start->equalTo($stop)
                ? $start->format('M j')
                : $start->format('M j') . ' – ' . $stop->format('M j');

            $options[] = ['n' => $n, 'label' => "Week {$n} · {$range}"];
        }

        return $options;
    }
}
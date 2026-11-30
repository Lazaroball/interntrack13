<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Activity extends Model
{
    protected $fillable = [
        'stage', 'level', 'name', 'description', 'submission_mode',
        'max_points', 'passing_points', 'is_required', 'is_active',
        'student_id', 'created_by',
    ];

    protected $casts = [
        'level'          => 'integer',
        'max_points'     => 'decimal:2',
        'passing_points' => 'decimal:2',
        'is_required'    => 'boolean',
        'is_active'      => 'boolean',
    ];

   protected static function booted(): void
{
    static::saving(function (self $a) {
        if ($a->max_points !== null) {
            $a->max_points = round((float) $a->max_points);
        }

        // Passing points default to the passing grade (75%) of the maximum, as a whole number.
        if ($a->passing_points === null && $a->max_points !== null) {
            $a->passing_points = round((float) $a->max_points * (float) config('grading.passing_grade', 75) / 100);
        } elseif ($a->passing_points !== null) {
            $a->passing_points = round((float) $a->passing_points);
        }
    });
}

    /* ------------------------------ Relationships ------------------------------ */

    public function schedules()   { return $this->hasMany(ActivitySchedule::class); }
    public function scores()      { return $this->hasMany(ActivityScore::class); }
    public function submissions() { return $this->hasMany(ActivitySubmission::class); }
    public function student()     { return $this->belongsTo(Student::class); }

    /* --------------------------------- Scopes --------------------------------- */

    public function scopeActive($q)   { return $q->where('is_active', true); }
    public function scopeEveryone($q) { return $q->whereNull('student_id'); }
    public function scopeForStage($q, string $stage) { return $q->where('stage', $stage); }

    public function scopeAppliesTo($q, int $studentId)
    {
        return $q->where(fn ($w) => $w->whereNull('student_id')->orWhere('student_id', $studentId));
    }

    /** Field Study level. Internship has no level. */
    public function scopeForLevel($q, ?int $level)
    {
        return $level ? $q->where('level', $level) : $q;
    }

    /* -------------------------------- Accessors -------------------------------- */

    public function getIsPerWeekAttribute(): bool
    {
        return $this->submission_mode === RequirementSchedule::MODE_PER_WEEK;
    }

    public function getPeriodKeyAttribute(): string
    {
        return StagePeriod::keyFor($this->stage, $this->level);
    }

    public function getScheduleSummaryAttribute(): string
    {
        if ($this->schedules->isEmpty()) {
            return 'Not scheduled';
        }

        $label = fn (Collection $rows) => $this->is_per_week
            ? 'once, any day'
            : collect(RequirementSchedule::DAYS)
                ->filter(fn ($d) => $rows->pluck('day_of_week')->contains($d))
                ->map(fn ($d) => ucfirst(substr($d, 0, 3)))->implode(', ');

        $parts = [];

        $every = $this->schedules->whereNull('week_number');
        if ($every->isNotEmpty()) {
            $parts[] = 'Every week · ' . $label($every);
        }

        foreach ($this->schedules->whereNotNull('week_number')->groupBy('week_number')->sortKeys() as $week => $rows) {
            $parts[] = "Week {$week} · " . $label($rows);
        }

        return implode('; ', $parts);
    }

    /* ---------------------------------- Schedule ---------------------------------- */

    /** per_day matches real weekdays only, per_week matches the "any" slot only. */
    public function isScheduledFor(int $week, string $day): bool
    {
        if ($this->is_per_week !== ($day === RequirementSchedule::ANY_DAY)) {
            return false;
        }

        $schedules = $this->relationLoaded('schedules') ? $this->schedules : $this->schedules()->get();

        return $schedules->contains(
            fn ($s) => $s->day_of_week === $day
                && ($s->week_number === null || $s->week_number === $week)
        );
    }

    /**
     * Every slot of this activity inside the stage dates.
     * @return array<int, array{week:int, day:string, date:Carbon}>
     */
    public function slots(StagePeriod $period): array
    {
        if (! $period->isConfigured()) {
            return [];
        }

        $any   = RequirementSchedule::ANY_DAY;
        $slots = [];

        for ($n = 1; $n <= RequirementSchedule::MAX_WEEKS && $period->containsWeek($n); $n++) {
            if ($this->is_per_week) {
                if ($this->isScheduledFor($n, $any)) {
                    $slots[] = ['week' => $n, 'day' => $any, 'date' => $period->weekStart($n)];
                }

                continue;
            }

            foreach (Deployment::DAYS as $day) {
                $date = $period->slotDate($n, $day);

                if ($date && $period->containsDate($date) && $this->isScheduledFor($n, $day)) {
                    $slots[] = ['week' => $n, 'day' => $day, 'date' => $date];
                }
            }
        }

        return $slots;
    }

    /**
     * Ranges for the edit form. Consecutive weeks with the same days are merged.
     * @return array<int, array{from:int, to:int, days:array<int,string>}>
     */
    public function rangesFor(?StagePeriod $period): array
    {
        $default = [['from' => 1, 'to' => 1, 'days' => RequirementSchedule::DEFAULT_DAYS]];

        if ($period === null || ! $period->isConfigured() || $this->schedules->isEmpty()) {
            return $default;
        }

        $last   = min($period->lastWeek() ?? 1, RequirementSchedule::MAX_WEEKS);
        $byWeek = [];

        foreach ($this->schedules as $row) {
            $weeks = $row->week_number === null ? range(1, $last) : [(int) $row->week_number];

            foreach ($weeks as $week) {
                if ($week > $last) {
                    continue;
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
            $days = array_values(array_filter(RequirementSchedule::DAYS, fn ($d) => in_array($d, $days, true)));
            $i    = count($ranges) - 1;

            if ($i >= 0 && $ranges[$i]['to'] === $week - 1 && $ranges[$i]['days'] === $days) {
                $ranges[$i]['to'] = $week;

                continue;
            }

            $ranges[] = ['from' => $week, 'to' => $week, 'days' => $days];
        }

        foreach ($ranges as $i => $r) {
            if ($r['days'] === []) {
                $ranges[$i]['days'] = RequirementSchedule::DEFAULT_DAYS;
            }
        }

        return $ranges ?: $default;
    }

    /**
     * Weeks => rows for one student and one period.
     * Each row: activity, week, day, date, opened, score (?ActivityScore), submission (?ActivitySubmission).
     * Scheduled slots come first; scores or files that no longer match the schedule are
     * added too, so nothing disappears.
     */
       public static function buildWeeks(StagePeriod $period, Collection $activities, Collection $scores, Collection $submissions): array
    {
        $today  = Carbon::today();
        $any    = RequirementSchedule::ANY_DAY;
        $weeks  = [];
        $placed = [];
        $byId   = $activities->keyBy('id');
        $key    = fn ($id, $w, $d) => "{$id}|{$w}|{$d}";

        $scoreIdx = $scores->keyBy(fn ($s) => $key($s->activity_id, $s->week_number, $s->day_of_week));
        $subIdx   = $submissions->keyBy(fn ($s) => $key($s->activity_id, $s->week_number, $s->day_of_week));

        $add = function (Activity $a, int $week, string $day, ?Carbon $date) use (&$weeks, &$placed, $key, $scoreIdx, $subIdx, $period, $today, $any) {
            $k = $key($a->id, $week, $day);

            if (isset($placed[$k])) {
                return;
            }

            $placed[$k] = true;
            $start      = $period->weekStart($week);

            $weeks[$week] ??= [
                'number' => $week,
                'start'  => $start,
                'end'    => $start?->copy()->addDays(6),
                'opened' => $start === null || $start->lte($today),
                'rows'   => [],
            ];

            // A file the coordinator sent back may be resubmitted even after its day has passed.
            $sub    = $subIdx->get($k);
            $late   = $sub?->status === ActivitySubmission::STATUS_REJECTED;
            $reason = $day === $any
                ? $period->weekSubmissionReason($week, $late)
                : $period->daySubmissionReason($date, $late);

            $weeks[$week]['rows'][] = [
                'activity'      => $a,
                'week'          => $week,
                'day'           => $day,
                'date'          => $date,
                'opened'        => $date === null || $date->lte($today),   // coordinator grading
                'can_submit'    => $reason === null,                       // student upload
                'submit_reason' => $reason,
                'score'         => $scoreIdx->get($k),
                'submission'    => $sub,
            ];
        };

        foreach ($activities as $a) {
            foreach ($a->slots($period) as $s) {
                $add($a, $s['week'], $s['day'], $s['date']);
            }
        }

        foreach ($scores->concat($submissions) as $row) {
            $a = $byId->get($row->activity_id);

            if (! $a || $row->week_number === null) {
                continue;
            }

            $day  = (string) $row->day_of_week;
            $date = $day === $any ? $period->weekStart($row->week_number) : $period->slotDate($row->week_number, $day);

            $add($a, (int) $row->week_number, $day, $date);
        }

        ksort($weeks);

        $order = fn ($r) => [$r['day'] === $any ? -1 : (int) array_search($r['day'], Deployment::DAYS, true), $r['activity']->name];

        foreach ($weeks as $n => $week) {
            $rows = collect($week['rows'])->sort(fn ($a, $b) => $order($a) <=> $order($b))->values();

            $weeks[$n]['rows']    = $rows->all();
            $weeks[$n]['total']   = $rows->count();
            $weeks[$n]['checked'] = $rows->filter(fn ($r) => $r['score'])->count();
            $weeks[$n]['review']  = $rows->filter(fn ($r) => $r['submission']?->needs_review)->count();
        }

        return $weeks;
    }

    /* ----------------------------------- Grades ----------------------------------- */

    /** The batch's school year: the one on the student's deployment for this stage, else the current one. */
    public static function schoolYearFor(Student $student, string $stage): string
    {
        $deployment = $student->deployments()
            ->where('program', $stage)
            ->where('status', '!=', 'cancelled')
            ->latest('id')
            ->first();

        return $deployment?->school_year ?: StagePeriod::currentSchoolYear();
    }

    /**
     * Grade summary for one student, stage and level.
     * Only CHECKED slots count. An unchecked slot is never treated as zero.
     * "Required" slots block completion only after their date has arrived.
     */
    public static function summaryFor(Student $student, string $stage, ?int $level = null): array
    {
        $acts = static::active()->forStage($stage)->forLevel($level)->appliesTo($student->id)
            ->with('schedules')->get();

        $period = ActivityPeriod::resolve(
            static::schoolYearFor($student, $stage),
            StagePeriod::keyFor($stage, $level)
        );

        $byId   = $acts->keyBy('id');
        $scores = ActivityScore::where('student_id', $student->id)
            ->whereIn('activity_id', $acts->pluck('id'))->get();

        $earned = $possible = 0.0;
        $done   = [];

        foreach ($scores as $s) {
            $earned   += (float) $s->earned_points;
            $possible += (float) $byId[$s->activity_id]->max_points;
            $done["{$s->activity_id}|{$s->week_number}|{$s->day_of_week}"] = true;
        }

        $today = Carbon::today();
        $slots = 0;
        $pendingRequired = 0;

        foreach ($acts as $a) {
            foreach ($a->slots($period) as $slot) {
                $slots++;

                if ($a->is_required
                    && $slot['date']->lte($today)
                    && ! isset($done["{$a->id}|{$slot['week']}|{$slot['day']}"])) {
                    $pendingRequired++;
                }
            }
        }

        $earned   = round($earned, 2);
        $possible = round($possible, 2);

        return [
            'total'            => max($slots, $scores->count()),
            'checked'          => $scores->count(),
            'earned'           => $earned,
            'possible'         => $possible,
            'grade'            => $possible > 0 ? round($earned / $possible * 100, 2) : null,
            'required_pending' => $pendingRequired,
            'required_done'    => $pendingRequired === 0,
        ];
    }
}
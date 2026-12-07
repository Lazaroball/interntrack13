<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class RequirementDefinition extends Model
{
    use HasFactory;

    public const SEMESTER_FIELD_STUDY = '1st Semester';
    public const SEMESTER_INTERNSHIP  = '2nd Semester';

    /** NULL gender = everyone. Same values the student import saves on students.gender. */
    public const GENDERS = ['Male', 'Female'];

    protected $fillable = [
        'name',
        'description',
        'stage',
        'phase',
        'level',        // Field Study ongoing only: 1 or 2
        'semester',     // Always follows the stage (see semesterFor)
        'submission_mode', // per_day (default) | per_week
        'is_required',
        'gender',       // NULL = everyone, 'Male' or 'Female' = that sex only
        'is_active',
        'created_by',
        'student_id',   // NULL = everyone. Set = extra requirement for that one student.
        'start_date',      // terminal only: when students may start submitting
        'end_date',        // terminal only: deadline
        'reopened_until',  // terminal only: coordinator reopen
    ];

    protected $casts = [
        'level'       => 'integer',
        'is_required' => 'boolean',
        'is_active'   => 'boolean',
        'start_date'     => 'date',
        'end_date'       => 'date',
        'reopened_until' => 'date',
    ];

    /** Field Study is always the 1st semester, Internship is always the 2nd. */
    public static function semesterFor(?string $stage): string
    {
        return $stage === 'Internship'
            ? self::SEMESTER_INTERNSHIP
            : self::SEMESTER_FIELD_STUDY;
    }

    protected static function booted(): void
    {
        // Whatever the form or controller sends, the semester always matches the stage.
        static::saving(function (self $definition) {
            $definition->semester = self::semesterFor($definition->stage);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function creator()
    {
        return $this->belongsTo(Coordinator::class, 'created_by');
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function submissions()
    {
        return $this->hasMany(Requirement::class, 'requirement_definition_id');
    }

    /** Which week + day this (ongoing) requirement appears on. */
    public function schedules()
    {
        return $this->hasMany(RequirementSchedule::class, 'requirement_definition_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForStage($query, string $stage)
    {
        return $query->where('stage', $stage);
    }

    public function scopeForSemester($query, string $semester)
    {
        return $query->where('semester', $semester);
    }

    /** Initial = phase 'initial', or empty/legacy. */
    public function scopeInitial($query)
    {
        return $query->where(fn ($q) => $q->where('phase', 'initial')->orWhereNull('phase'));
    }

    public function scopeOngoing($query)
    {
        return $query->where('phase', 'ongoing');
    }
    public function scopeTerminal($query)
{
    return $query->where('phase', 'terminal');
}

    /** Requirements for everyone only (no per-student extras). */
    public function scopeEveryone($query)
    {
        return $query->whereNull('student_id');
    }

    /**
     * Requirements that apply to this student: the ones for everyone plus their own
     * (older) extras, limited to the requirements for every sex or the student's own.
     * A student with no sex saved only gets the requirements for everyone.
     */
    public function scopeAppliesTo($query, Student|int $student)
    {
        $student = $student instanceof Student ? $student : Student::find($student);

        $studentId = $student?->id ?? 0;
        $gender    = self::normalizeGender($student?->gender);

        return $query
            ->where(fn ($q) => $q->whereNull('student_id')->orWhere('student_id', $studentId))
            ->where(fn ($q) => $q->whereNull('gender')
                ->when($gender !== null, fn ($g) => $g->orWhere('gender', $gender)));
    }

    /** Same rule as scopeAppliesTo, for a definition that is already loaded. */
    public function appliesToStudent(Student $student): bool
    {
        if ($this->student_id !== null && (int) $this->student_id !== $student->id) {
            return false;
        }

        return $this->gender === null
            || $this->gender === self::normalizeGender($student->gender);
    }

    /** 'MALE', 'm', 'Male' -> 'Male'. Anything else -> null. */
    public static function normalizeGender(?string $value): ?string
    {
        return match (strtoupper(substr(trim((string) $value), 0, 1))) {
            'M'     => 'Male',
            'F'     => 'Female',
            default => null,
        };
    }

    /** "Everyone", "Male only" or "Female only". */
    public function getGenderLabelAttribute(): string
    {
        return $this->gender ? "{$this->gender} only" : 'Everyone';
    }

    /*
    |--------------------------------------------------------------------------
    | Lock (Initial and Terminal)
    |--------------------------------------------------------------------------
    | From the start of the admin's current semester the coordinator can add and
    | edit Initial and Terminal requirements. Once any student uploads a file for
    | that stage + phase, the phase locks until the admin starts a new semester.
    | Ongoing requirements never lock.
    */

    public const LOCKABLE_PHASES = ['initial', 'terminal'];

    /** @var array<string, bool> one query per stage + phase per request */
    private static array $lockCache = [];

    public static function phaseLocked(string $stage, ?string $phase): bool
    {
        $phase = in_array($phase, [null, ''], true) ? 'initial' : $phase;

        if (! in_array($phase, self::LOCKABLE_PHASES, true)) {
            return false;
        }

        $startedAt = TermSetting::startedAt();

        if ($startedAt === null) {
            return false;
        }

        $key = "{$stage}|{$phase}|{$startedAt->timestamp}";

        return self::$lockCache[$key] ??= Requirement::query()
            ->whereNotNull('file_path')
            ->where('submitted_at', '>=', $startedAt)
            ->whereHas('requirementDefinition', fn ($d) => $d
                ->where('stage', $stage)
                ->when(
                    $phase === 'initial',
                    fn ($q) => $q->where(fn ($p) => $p->where('phase', 'initial')->orWhereNull('phase')),
                    fn ($q) => $q->where('phase', $phase)
                ))
            ->exists();
    }

    public function getIsLockedAttribute(): bool
    {
        return self::phaseLocked($this->stage, $this->phase);
    }

    /** Field Study ongoing level. A missing level is treated as Field Study 1. */
    public function scopeForLevel($query, int $level)
    {
        return $query->where(function ($q) use ($level) {
            $q->where('level', $level);

            if ($level === 1) {
                $q->orWhereNull('level');
            }
        });
    }

    /** Requirements that appear on this week + day (an "every week" row matches any week). */
    public function scopeScheduledFor($query, int $week, string $day)
    {
        return $query->whereHas('schedules', fn ($s) => $s
            ->where('day_of_week', $day)
            ->where(fn ($w) => $w->whereNull('week_number')->orWhere('week_number', $week)));
    }

    /*
    |--------------------------------------------------------------------------
    | Grouping helpers
    |--------------------------------------------------------------------------
    */

    public function getIsOngoingAttribute(): bool
    {
        return $this->phase === 'ongoing';
    }
    public function getIsTerminalAttribute(): bool
{
    return $this->phase === 'terminal';
}

/*
|--------------------------------------------------------------------------
| Terminal dates (each terminal requirement has its own)
|--------------------------------------------------------------------------
*/

public function hasTerminalDates(): bool
{
    return $this->start_date !== null && $this->end_date !== null;
}

public function isReopened(): bool
{
    return $this->reopened_until !== null && \Carbon\Carbon::today()->lte($this->reopened_until);
}

/** not_set | upcoming | open | reopened | closed */
public function state(): string
{
    if (! $this->hasTerminalDates()) {
        return 'not_set';
    }

    $today = \Carbon\Carbon::today();

    if ($today->lt($this->start_date)) {
        return 'upcoming';
    }

    if ($today->gt($this->end_date)) {
        return $this->isReopened() ? 'reopened' : 'closed';
    }

    return 'open';
}

/** Null when students may submit, otherwise the reason they can't. */
public function terminalBlockReason(): ?string
{
    return match ($this->state()) {
        'not_set'  => "The coordinator has not set the dates for \"{$this->name}\" yet.",
        'upcoming' => "\"{$this->name}\" opens on {$this->start_date->format('M d, Y')}.",
        'closed'   => "\"{$this->name}\" closed on {$this->end_date->format('M d, Y')}. Ask your coordinator to reopen it.",
        default    => null,
    };
}

    /** One file per week (stored with day "any") instead of one per scheduled day. */
    public function getIsPerWeekAttribute(): bool
    {
        return $this->submission_mode === RequirementSchedule::MODE_PER_WEEK;
    }

    /** field_study_1 | field_study_2 | internship for ongoing requirements, null for initial. */
    public function getPeriodKeyAttribute(): ?string
    {
        return $this->is_ongoing
            ? StagePeriod::keyFor($this->stage, $this->level)
            : null;
    }

    /** field_study_initial | field_study_1 | field_study_2 | internship_initial | internship */
    public function getSectionKeyAttribute(): string
{
    if ($this->is_ongoing) {
        return $this->period_key;
    }

    if ($this->is_terminal) {
        return $this->stage === 'Internship' ? 'internship_terminal' : 'field_study_terminal';
    }

    return $this->stage === 'Internship' ? 'internship_initial' : 'field_study_initial';
}

    /*
    |--------------------------------------------------------------------------
    | Schedule helpers
    |--------------------------------------------------------------------------
    */

    /**
     * per_day requirements match real weekdays only; per_week requirements
     * match the "any" slot only.
     */
    public function isScheduledFor(int $week, string $day): bool
    {
        if ($this->is_per_week !== ($day === RequirementSchedule::ANY_DAY)) {
            return false;
        }

        $schedules = $this->relationLoaded('schedules')
            ? $this->schedules
            : $this->schedules()->get();

        return $schedules->contains(
            fn ($s) => $s->day_of_week === $day
                && ($s->week_number === null || $s->week_number === $week)
        );
    }

    /** Short text for the definitions list, e.g. "Every week · Fri" or "Week 3 · Mon, Wed". */
    public function getScheduleSummaryAttribute(): string
    {
        if ($this->is_terminal) {
    return $this->hasTerminalDates()
        ? $this->start_date->format('M d, Y') . ' – ' . $this->end_date->format('M d, Y')
        : 'Dates not set';
}

if ($this->phase !== 'ongoing') {
    return 'Submitted once';
}

        if ($this->schedules->isEmpty()) {
            return 'Not scheduled';
        }

        $label = fn (Collection $rows) => $this->is_per_week
            ? 'once, any day'
            : self::shortDays($rows->pluck('day_of_week'));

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

    private static function shortDays(Collection $days): string
    {
        return collect(RequirementSchedule::DAYS)
            ->filter(fn ($d) => $days->contains($d))
            ->map(fn ($d) => ucfirst(substr($d, 0, 3)))
            ->implode(', ');
    }
}
<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * The current semester, set by the admin. 1st Semester = Field Study, 2nd Semester = Internship.
 * It decides which stage a student list import goes to. It does NOT open or close submissions:
 * the coordinator's stage dates still do that.
 */
class TermSetting extends Model
{
    public const FIRST  = RequirementDefinition::SEMESTER_FIELD_STUDY;   // 1st Semester
    public const SECOND = RequirementDefinition::SEMESTER_INTERNSHIP;    // 2nd Semester

    protected $fillable = ['school_year', 'semester', 'started_at', 'updated_by'];

    protected $casts = [
        'started_at' => 'datetime',
    ];

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function row(): ?self
    {
        return static::query()->first();
    }

    public static function isSet(): bool
    {
        return static::row() !== null;
    }

    /** June to December = 1st Semester, January to May = 2nd. Only used until the admin sets one. */
    public static function calendarDefault(): string
    {
        $month = now()->month;

        return $month >= 6 && $month <= 12 ? self::FIRST : self::SECOND;
    }

    public static function semester(): string
    {
        // The admin's stage dates decide first. Without dates, the old saved semester or the calendar is used.
        if ($window = TermWindow::current()) {
            return $window->stage === 'Internship' ? self::SECOND : self::FIRST;
        }

        return static::row()?->semester ?: static::calendarDefault();
    }

    public static function schoolYear(): string
    {
        return static::row()?->school_year ?: StagePeriod::currentSchoolYear();
    }

    /** 'Field Study' or 'Internship'. */
    public static function stage(): string
    {
        return static::semester() === self::SECOND ? 'Internship' : 'Field Study';
    }

    /**
     * When the current semester (and so the current stage) started.
     * Initial and Terminal requirements lock once a student uploads after this time.
     * Null when the admin has not set a semester yet (then nothing locks).
     */
    public static function startedAt(): ?Carbon
    {
        if ($window = TermWindow::current()) {
            $start = $window->start_date->copy()->startOfDay();

            return $start->lte(now()) ? $start : null;   // a stage that has not started locks nothing
        }

        $row = static::row();

        return $row?->started_at ?? $row?->updated_at;
    }

    public static function change(string $semester, ?int $userId): self
    {
        $row        = static::row() ?? new static();
        $schoolYear = StagePeriod::currentSchoolYear();

        // A new stage starts only when the semester or school year really changes.
        // Saving the same semester again does not unlock the requirements.
        $isNewStage = ! $row->exists
            || $row->semester !== $semester
            || $row->school_year !== $schoolYear;

        $row->fill([
            'school_year' => $schoolYear,
            'semester'    => $semester,
            'updated_by'  => $userId,
        ]);

        if ($isNewStage) {
            $row->started_at = now();
        }

        $row->save();

        return $row;
    }
}

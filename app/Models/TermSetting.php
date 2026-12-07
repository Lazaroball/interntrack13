<?php

namespace App\Models;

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

    protected $fillable = ['school_year', 'semester', 'updated_by'];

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

    public static function change(string $semester, ?int $userId): self
    {
        $row = static::row() ?? new static();

        $row->fill([
            'school_year' => StagePeriod::currentSchoolYear(),
            'semester'    => $semester,
            'updated_by'  => $userId,
        ])->save();

        return $row;
    }
}

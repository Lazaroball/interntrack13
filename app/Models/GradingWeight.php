<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Grading percentages for one batch (school year), set by the coordinator.
 *
 *  Field Study 1 : 100% activities (fixed)
 *  Field Study 2 : fs2_activities % activities + fs2_school % Cooperating Teacher grade
 *  Internship    : internship_activities % activities + internship_evaluation % evaluation (demo)
 *
 * A school year with no row uses the newest earlier row; with none, config/grading.php.
 * Only NEW batches can be changed: a school year is locked once it has a deployment,
 * so students already in progress never change.
 */
class GradingWeight extends Model
{
    protected $fillable = ['school_year', 'fs2_activities', 'fs2_school', 'internship_activities', 'internship_evaluation', 'updated_by'];

    protected $casts = [
        'fs2_activities'        => 'float',
        'fs2_school'            => 'float',
        'internship_activities' => 'float',
        'internship_evaluation' => 'float',
    ];

    /** Per-request cache: school year => weights. */
    private static array $cache = [];

    public static function flushCache(): void
    {
        static::$cache = [];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Weights from config/grading.php (used when no school year row applies). */
    public static function defaults(): array
    {
        return [
            'field_study_1' => ['activities' => 1.0],
            'field_study_2' => config('grading.weights.field_study_2', ['activities' => 0.5, 'school' => 0.5]),
            'internship'    => config('grading.weights.internship', ['activities' => 0.4, 'evaluators' => 0.6]),
        ];
    }

    /** The row that applies to a school year: its own, else the newest earlier one. */
    public static function rowFor(?string $schoolYear): ?self
    {
        $schoolYear ??= StagePeriod::currentSchoolYear();

        return static::where('school_year', '<=', $schoolYear)
            ->orderByDesc('school_year')
            ->first();
    }

    /**
     * Weights (as fractions, same shape as config('grading.weights')) for a school year.
     *
     * @return array{field_study_1: array, field_study_2: array, internship: array}
     */
    public static function weightsFor(?string $schoolYear): array
    {
        $schoolYear ??= StagePeriod::currentSchoolYear();

        if (isset(static::$cache[$schoolYear])) {
            return static::$cache[$schoolYear];
        }

        $row = static::rowFor($schoolYear);

        return static::$cache[$schoolYear] = $row ? $row->toWeights() : static::defaults();
    }

    /** Weights of one stage for a student's batch. $key: field_study_1 | field_study_2 | internship */
    public static function forStudent(Student $student, string $key): array
    {
        $stage = $key === 'internship' ? 'Internship' : 'Field Study';

        return static::weightsFor(Activity::schoolYearFor($student, $stage))[$key];
    }

    public function toWeights(): array
    {
        return [
            'field_study_1' => ['activities' => 1.0],
            'field_study_2' => [
                'activities' => round($this->fs2_activities / 100, 4),
                'school'     => round($this->fs2_school / 100, 4),
            ],
            'internship' => [
                'activities' => round($this->internship_activities / 100, 4),
                'evaluators' => round($this->internship_evaluation / 100, 4),
            ],
        ];
    }

    /** A school year is locked once any student is deployed in it (students in progress keep their percentages). */
    public static function isLocked(string $schoolYear): bool
    {
        return Deployment::where('school_year', $schoolYear)->exists()
            || $schoolYear < StagePeriod::currentSchoolYear();
    }

    /** 0.5 -> "50", 0.333 -> "33.3" */
    public static function pct(float $fraction): string
    {
        $v = round($fraction * 100, 2);

        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}

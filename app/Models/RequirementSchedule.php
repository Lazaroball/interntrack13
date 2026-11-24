<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequirementSchedule extends Model
{
    /** Weekday keys in calendar order. */
    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /** Default days offered on a new requirement. */
    public const DEFAULT_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];

    /** Stored in day_of_week (schedules AND submissions) for per_week requirements. */
    public const ANY_DAY = 'any';

    public const MODE_PER_DAY  = 'per_day';
    public const MODE_PER_WEEK = 'per_week';
    public const MODES         = [self::MODE_PER_DAY, self::MODE_PER_WEEK];

    /**
     * Technical ceiling only (one year of weeks). The real number of weeks of a
     * stage comes from its start and end dates (StagePeriod::lastWeek()).
     */
    public const MAX_WEEKS = 53;

    /** Used ONLY when a stage has a start date but no end date. */
    public const DEFAULT_WEEKS = 15;

    protected $fillable = [
        'requirement_definition_id',
        'week_number',   // NULL = every week
        'day_of_week',   // monday..sunday, or "any" for per_week requirements
    ];

    protected $casts = [
        'week_number' => 'integer',
    ];

    public function definition()
    {
        return $this->belongsTo(RequirementDefinition::class, 'requirement_definition_id');
    }

    /** "Monday" for a weekday, "Whole week" for the "any" slot. */
    public static function dayLabel(?string $day): string
    {
        return $day === self::ANY_DAY ? 'Whole week' : ucfirst((string) $day);
    }
}
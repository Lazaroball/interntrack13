<?php

namespace App\Models;

use Illuminate\Support\Collection;

/**
 * Stage dates for ACTIVITIES only. Same behaviour as StagePeriod (Requirements),
 * but stored in its own table so the two never depend on each other.
 */
class ActivityPeriod extends StagePeriod
{
    protected $table = 'activity_periods';

    /** All three periods of a school year. Missing ones are "not set" (no default date). */
    public static function allFor(string $schoolYear): Collection
    {
        $rows = static::where('school_year', $schoolYear)->get()->keyBy('stage_key');

        return collect(self::KEYS)->mapWithKeys(fn ($key) => [
            $key => $rows->get($key) ?? new static(['school_year' => $schoolYear, 'stage_key' => $key]),
        ]);
    }

    public static function resolve(string $schoolYear, string $key): StagePeriod
    {
        return static::allFor($schoolYear)->get($key);
    }

    public function isDefaultDate(): bool
    {
        return false;
    }
}
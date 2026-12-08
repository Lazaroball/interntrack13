<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The one row of SMS settings the admin controls. */
class SmsSetting extends Model
{
    protected $fillable = [
        'enabled', 'events', 'per_student_daily', 'daily_limit', 'monthly_limit',
        'quiet_start', 'quiet_end', 'delay_minutes',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'events'  => 'array',
    ];

    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }

    /** Is this event allowed to send a text? A missing list means every event is on. */
    public function allows(string $event): bool
    {
        if (! array_key_exists($event, config('sms.events', []))) {
            return false;
        }

        return $this->events === null || in_array($event, $this->events, true);
    }
}

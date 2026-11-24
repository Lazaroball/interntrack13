<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivitySchedule extends Model
{
    protected $fillable = ['activity_id', 'week_number', 'day_of_week'];

    protected $casts = ['week_number' => 'integer'];

    public function activity() { return $this->belongsTo(Activity::class); }
}
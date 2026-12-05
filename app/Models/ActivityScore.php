<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityScore extends Model
{
    protected $fillable = [
        'activity_id', 'student_id', 'week_number', 'day_of_week',
        'earned_points', 'remarks', 'checked_at', 'checked_by', 'checked_by_supervising_teacher_id',
    ];

    protected $casts = [
        'week_number'   => 'integer',
        'earned_points' => 'decimal:2',
        'checked_at'    => 'datetime',
    ];

    public function activity() { return $this->belongsTo(Activity::class); }
    public function student()  { return $this->belongsTo(Student::class); }
    public function checker()  { return $this->belongsTo(Coordinator::class, 'checked_by'); }
}
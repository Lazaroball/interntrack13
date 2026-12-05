<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivitySubmission extends Model
{
    public const STATUS_PENDING     = 'pending';
    public const STATUS_APPROVED    = 'approved';   // checked: the coordinator entered the points
    public const STATUS_REJECTED    = 'rejected';
    public const STATUS_RESUBMITTED = 'resubmitted';

    public const NEEDS_REVIEW = [self::STATUS_PENDING, self::STATUS_RESUBMITTED];

    protected $fillable = [
        'activity_id', 'student_id', 'week_number', 'day_of_week',
        'file_path', 'original_name', 'status', 'remarks',
        'submitted_at', 'reviewed_at', 'reviewed_by', 'reviewed_by_supervising_teacher_id',
                'offline_queued_at', 'client_uuid',
    ];

    protected $casts = [
        'week_number'  => 'integer',
        'submitted_at' => 'datetime',
        'reviewed_at'  => 'datetime',
                'offline_queued_at' => 'datetime',
    ];

    public function activity() { return $this->belongsTo(Activity::class); }
    public function student()  { return $this->belongsTo(Student::class); }
    public function reviewer() { return $this->belongsTo(Coordinator::class, 'reviewed_by'); }

    public function getIsLockedAttribute(): bool   { return $this->status === self::STATUS_APPROVED; }
    public function getNeedsReviewAttribute(): bool { return in_array($this->status, self::NEEDS_REVIEW, true); }

    public function getDisplayNameAttribute(): string
    {
        return $this->original_name ?: basename((string) $this->file_path);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED    => 'Checked',
            self::STATUS_REJECTED    => 'Sent back',
            self::STATUS_RESUBMITTED => 'Resubmitted',
            default                  => 'Waiting for checking',
        };
    }
}
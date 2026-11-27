<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailyLog extends Model
{
    use HasFactory;

    public const TZ = 'Asia/Manila';

    public const STATUS_WAITING_HEAD     = 'waiting_head';     // Time In tapped, waiting for the reviewer (head or CT)
    public const STATUS_IN_PROGRESS      = 'in_progress';      // Time In accepted, the clock is running
    public const STATUS_WAITING_TIMEOUT  = 'waiting_timeout';  // Time Out tapped, waiting for the reviewer
    public const STATUS_AWAITING_TEACHER = 'awaiting_teacher'; // collected by the Student Head, waiting for the CT to confirm
    public const STATUS_COMPLETED        = 'completed';        // confirmed and counted
    public const STATUS_CANCELLED        = 'cancelled';        // counts nothing
    public const STATUS_EXPIRED          = 'expired';          // waited 15 days, now with the coordinator

    /** A waiting entry can wait this long before it escalates to the coordinator. */
    public const REVIEW_WINDOW_DAYS = 15;

    /** The CT gets a reminder this many days after the entry started waiting. */
    public const REMINDER_AFTER_DAYS = 10;

    /** What the coordinator decided on an expired entry. */
    public const DECISION_ACCEPTED = 'accepted';
    public const DECISION_EDITED   = 'edited';
    public const DECISION_REJECTED = 'rejected';

    protected $fillable = [
        'student_id', 'deployment_id', 'date',
        'time_in', 'time_out', 'requested_time_in', 'requested_time_out',
        'hours_rendered', 'gps_location', 'remarks', 'status',

        'time_in_lat', 'time_in_lng', 'time_in_accuracy_m', 'time_in_distance_m',
        'time_out_lat', 'time_out_lng', 'time_out_accuracy_m', 'time_out_distance_m',

        'time_in_reviewed_by', 'time_in_reviewed_at',
        'time_out_reviewed_by', 'time_out_reviewed_at',
        'edit_reason',

        'paused_at', 'paused_by', 'pause_reason',
        'cancelled_at', 'cancelled_by', 'cancel_reason',
        'auto_closed',

        'recorded_by_head', 'recorded_by', 'photo_path', 'photo_removed_at',
        'recorded_lat', 'recorded_lng',

        // Cooperating Teacher actions
        'time_in_reviewed_by_teacher', 'time_out_reviewed_by_teacher',
        'paused_by_teacher', 'cancelled_by_teacher', 'recorded_by_teacher',

        // 15-day window and escalation to the coordinator
        'review_expires_at', 'reminder_sent_at',
        'expired_at', 'expired_from',
        'expired_decision', 'expired_decided_by', 'expired_decided_at',
    ];

    protected $casts = [
        'date'                 => 'date',
        'hours_rendered'       => 'decimal:2',
        'time_in_reviewed_at'  => 'datetime',
        'time_out_reviewed_at' => 'datetime',
        'paused_at'            => 'datetime',
        'cancelled_at'         => 'datetime',
        'photo_removed_at'     => 'datetime',
        'auto_closed'          => 'boolean',
        'recorded_by_head'     => 'boolean',
        'review_expires_at'    => 'datetime',
        'reminder_sent_at'     => 'datetime',
        'expired_at'           => 'datetime',
        'expired_decided_at'   => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function deployment()
    {
        return $this->belongsTo(Deployment::class);
    }

    // Student Head actions
    public function timeInReviewer()
    {
        return $this->belongsTo(Student::class, 'time_in_reviewed_by');
    }

    public function timeOutReviewer()
    {
        return $this->belongsTo(Student::class, 'time_out_reviewed_by');
    }

    public function recorder()
    {
        return $this->belongsTo(Student::class, 'recorded_by');
    }

    // Cooperating Teacher actions
    public function timeInTeacher()
    {
        return $this->belongsTo(CooperatingTeacher::class, 'time_in_reviewed_by_teacher');
    }

    public function timeOutTeacher()
    {
        return $this->belongsTo(CooperatingTeacher::class, 'time_out_reviewed_by_teacher');
    }

    public function pausedByTeacher()
    {
        return $this->belongsTo(CooperatingTeacher::class, 'paused_by_teacher');
    }

    public function cancelledByTeacher()
    {
        return $this->belongsTo(CooperatingTeacher::class, 'cancelled_by_teacher');
    }

    public function recorderTeacher()
    {
        return $this->belongsTo(CooperatingTeacher::class, 'recorded_by_teacher');
    }

    // Coordinator decision on an expired entry
    public function expiredDecider()
    {
        return $this->belongsTo(Coordinator::class, 'expired_decided_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    /** Only confirmed time counts toward hours. */
    public function scopeCounted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    /** Entries still waiting for someone (reviewer, or the CT after the head collected them). */
    public function scopeWaiting($query)
    {
        return $query->whereIn('status', [
            self::STATUS_WAITING_HEAD,
            self::STATUS_WAITING_TIMEOUT,
            self::STATUS_AWAITING_TEACHER,
        ]);
    }

    /**
     * Rows that block a new Time In (still open or waiting for the first review).
     * awaiting_teacher does NOT block: the student's own part is finished.
     * Expired rows do not block.
     */
    public function scopeOpenSession($query)
    {
        return $query->whereIn('status', [
            self::STATUS_WAITING_HEAD,
            self::STATUS_IN_PROGRESS,
            self::STATUS_WAITING_TIMEOUT,
        ]);
    }

    /** Expired and still waiting for the coordinator's decision. */
    public function scopeExpiredPending($query)
    {
        return $query->where('status', self::STATUS_EXPIRED)->whereNull('expired_decision');
    }

    /** Waiting entries whose 15 days are over. */
    public function scopeDueForExpiry($query)
    {
        return $query->waiting()
            ->whereNotNull('review_expires_at')
            ->where('review_expires_at', '<=', now());
    }

    /** Waiting entries that reached day 10 and have not had a reminder yet. */
    public function scopeDueForReminder($query)
    {
        return $query->waiting()
            ->whereNotNull('review_expires_at')
            ->whereNull('reminder_sent_at')
            ->where('review_expires_at', '>', now())
            ->where('review_expires_at', '<=', now()->addDays(self::REVIEW_WINDOW_DAYS - self::REMINDER_AFTER_DAYS));
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getIsInProgressAttribute(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    public function getIsCompletedAttribute(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    /** Waiting for the FIRST review (head or CT). The student's page uses this. */
    public function getNeedsApprovalAttribute(): bool
    {
        return in_array($this->status, [self::STATUS_WAITING_HEAD, self::STATUS_WAITING_TIMEOUT], true);
    }

    /** Collected by the Student Head and waiting for the CT to confirm. */
    public function getIsAwaitingTeacherAttribute(): bool
    {
        return $this->status === self::STATUS_AWAITING_TEACHER;
    }

    /** Waiting for anybody (used by the 15-day counters). */
    public function getIsWaitingReviewAttribute(): bool
    {
        return $this->needs_approval || $this->is_awaiting_teacher;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_WAITING_HEAD     => 'Time In waiting for approval',
            self::STATUS_IN_PROGRESS      => 'In Progress',
            self::STATUS_WAITING_TIMEOUT  => 'Time Out waiting for approval',
            self::STATUS_AWAITING_TEACHER => 'Waiting for Cooperating Teacher',
            self::STATUS_COMPLETED        => $this->paused_at
                ? 'Paused'
                : ($this->expired_decision ? 'Completed (decided by coordinator)' : 'Completed'),
            self::STATUS_CANCELLED        => $this->expired_decision === self::DECISION_REJECTED
                ? 'Rejected by coordinator'
                : 'Cancelled',
            self::STATUS_EXPIRED          => 'Expired, with the coordinator',
            default                       => ucfirst((string) $this->status),
        };
    }

    /** Old rows (before approval was required) have no reviewer at all. */
    public function getIsLegacyAttribute(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && $this->time_in_reviewed_by === null
            && $this->time_in_reviewed_by_teacher === null
            && $this->expired_decision === null
            && ! $this->recorded_by_head
            && $this->recorded_by_teacher === null;
    }

    /** Recorded for a student with the live camera, by a head or a CT. */
    public function getWasRecordedAttribute(): bool
    {
        return $this->recorded_by_head || $this->recorded_by_teacher !== null;
    }

    public function getHasPhotoAttribute(): bool
    {
        return filled($this->photo_path) && $this->photo_removed_at === null;
    }

    /** Who accepted the Time In: a CT or a Student Head. */
    public function getTimeInReviewerNameAttribute(): ?string
    {
        return $this->timeInTeacher?->full_name ?? $this->timeInReviewer?->full_name;
    }

    public function getTimeOutReviewerNameAttribute(): ?string
    {
        return $this->timeOutTeacher?->full_name ?? $this->timeOutReviewer?->full_name;
    }

    /** The Student Head who collected the Time Out (null when the CT acted alone). */
    public function getCollectedByNameAttribute(): ?string
    {
        return $this->timeOutReviewer?->full_name;
    }

    /** The CT who confirmed the Time Out. */
    public function getConfirmedByNameAttribute(): ?string
    {
        return $this->timeOutTeacher?->full_name;
    }

    public function getRecordedByNameAttribute(): ?string
    {
        return $this->recorderTeacher?->full_name ?? $this->recorder?->full_name;
    }

    /*
    |--------------------------------------------------------------------------
    | 15-day window ("waiting 3 days, expires in 12")
    |--------------------------------------------------------------------------
    */

    /** When the current waiting period started. */
    public function getReviewStartedAtAttribute(): ?Carbon
    {
        if ($this->review_expires_at) {
            return $this->review_expires_at->copy()->subDays(self::REVIEW_WINDOW_DAYS);
        }

        return $this->updated_at ?? $this->created_at;
    }

    private function reviewDeadline(): ?Carbon
    {
        return $this->review_expires_at
            ?? $this->review_started_at?->copy()->addDays(self::REVIEW_WINDOW_DAYS);
    }

    /** Whole days this entry has been waiting. Null when it is not waiting. */
    public function getWaitingDaysAttribute(): ?int
    {
        $start = $this->review_started_at;

        if (! $this->is_waiting_review || ! $start) {
            return null;
        }

        return (int) floor(max(0, now()->timestamp - $start->timestamp) / 86400);
    }

    /** Days left before it expires. Null when it is not waiting. */
    public function getDaysLeftAttribute(): ?int
    {
        $deadline = $this->reviewDeadline();

        if (! $this->is_waiting_review || ! $deadline) {
            return null;
        }

        return max(0, (int) ceil(($deadline->timestamp - now()->timestamp) / 86400));
    }

    /** Full timestamps (MySQL TIME has no date part), in Philippines time. */
    public function startsAt(): ?Carbon
    {
        return $this->time_in
            ? Carbon::parse($this->date->toDateString() . ' ' . $this->time_in, self::TZ)
            : null;
    }

    public function endsAt(): ?Carbon
    {
        return $this->time_out
            ? Carbon::parse($this->date->toDateString() . ' ' . $this->time_out, self::TZ)
            : null;
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ObservationSchedule extends Model
{
    use HasFactory;

    const STATUS_SCHEDULED = 'scheduled';
    const STATUS_COMPLETED = 'completed';
    const STATUS_CANCELLED = 'cancelled';

    const PROGRAM_FIELD_STUDY = 'Field Study';
    const PROGRAM_INTERNSHIP  = 'Internship';

    protected $fillable = [
        'student_id',
        'supervisor_id',
        'deployment_id',
        'program',
        'is_surprise',
        'surprise_visit_request_id',
        'block',
        'observation_date',
        'observation_time',
        'venue',
        'remarks',
        'note',
        'status',
        'completed_at',
    ];

    protected $casts = [
        'observation_date' => 'date',
        'completed_at'     => 'datetime',
        'is_surprise'      => 'boolean',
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

    public function supervisor()
    {
        return $this->belongsTo(Supervisor::class);
    }

    public function deployment()
    {
        return $this->belongsTo(Deployment::class);
    }

    public function evaluation()
    {
        return $this->hasOne(Evaluation::class, 'observation_schedule_id');
    }

    public function surpriseVisitRequest()
    {
        return $this->belongsTo(SurpriseVisitRequest::class, 'surprise_visit_request_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeScheduled($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', self::STATUS_CANCELLED);
    }

    public function scopeNotCancelled($query)
    {
        return $query->where('status', '!=', self::STATUS_CANCELLED);
    }

    public function scopeFieldStudy($query)
    {
        return $query->where('program', self::PROGRAM_FIELD_STUDY);
    }

    /** Internship FINAL observations only (graded). Internship surprise visits are excluded. */
    public function scopeInternship($query)
    {
        return $query->where('program', self::PROGRAM_INTERNSHIP)
                     ->where('is_surprise', false);
    }

    /** Internship surprise visits (not graded). */
    public function scopeInternshipSurprise($query)
    {
        return $query->where('program', self::PROGRAM_INTERNSHIP)
                     ->where('is_surprise', true);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers / Accessors
    |--------------------------------------------------------------------------
    */

    /** True only for the graded Internship final observation. */
    public function getIsInternshipAttribute(): bool
    {
        return $this->program === self::PROGRAM_INTERNSHIP && ! $this->is_surprise;
    }

    public function getIsFieldStudyAttribute(): bool
    {
        return $this->program === self::PROGRAM_FIELD_STUDY;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_SCHEDULED => 'Scheduled',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst((string) $this->status),
        };
    }
}
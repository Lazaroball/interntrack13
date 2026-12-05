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

    /**
     * Internship visits (not graded). Stored with is_surprise = true: scheduled by the
     * supervisor or from a coordinator's surprise visit request.
     */
    public function scopeInternshipSurprise($query)
    {
        return $query->where('program', self::PROGRAM_INTERNSHIP)
                     ->where('is_surprise', true);
    }

    /** Alias: Internship visits (not graded). */
    public function scopeInternshipVisits($query)
    {
        return $this->scopeInternshipSurprise($query);
    }

    /** Visits only (Field Study and Internship visits). The Internship final observation is excluded. */
    public function scopeVisits($query)
    {
        return $query->where(fn ($q) => $q->where('program', self::PROGRAM_FIELD_STUDY)
            ->orWhere(fn ($q) => $q->where('program', self::PROGRAM_INTERNSHIP)->where('is_surprise', true)));
    }

    /** Completed or cancelled: shown in History. */
    public function scopeClosed($query)
    {
        return $query->whereIn('status', [self::STATUS_COMPLETED, self::STATUS_CANCELLED]);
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

    /** A visit (Field Study or Internship), never graded. */
    public function getIsVisitAttribute(): bool
    {
        return ! $this->is_internship;
    }

    /** "Field Study (Visit)", "Internship (Visit)" or "Final Observation". */
    public function getTypeLabelAttribute(): string
    {
        if ($this->is_internship) {
            return 'Final Observation';
        }

        return $this->program === self::PROGRAM_INTERNSHIP ? 'Internship (Visit)' : 'Field Study (Visit)';
    }

    /** The scheduled date has arrived (the Evaluate button opens on this day). */
    public function isDue(): bool
    {
        return $this->observation_date !== null && $this->observation_date->lte(today());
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
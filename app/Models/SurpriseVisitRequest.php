<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The coordinator asks a supervisor to make a surprise visit at a partner school. */
class SurpriseVisitRequest extends Model
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'partner_school_id',
        'supervisor_id',
        'report_id',
        'coordinator_id',
        'note',
        'status',
    ];

    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class)->withTrashed();
    }

    public function supervisor()
    {
        return $this->belongsTo(Supervisor::class);
    }

    public function report()
    {
        return $this->belongsTo(HeadUnavailabilityReport::class, 'report_id');
    }

    public function observations()
    {
        return $this->hasMany(ObservationSchedule::class, 'surprise_visit_request_id');
    }

    /** Waiting for the supervisor. */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /** Still active: pending or scheduled. */
    public function scopeOpen($query)
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_SCHEDULED]);
    }

    public function getStatusLabelAttribute(): string
    {
        return ucfirst((string) $this->status);
    }

    /**
     * Keeps the status in line with the visits scheduled from this request.
     * No active visits -> pending. All active visits completed -> completed. Otherwise scheduled.
     */
    public function syncStatus(): void
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return;
        }

        $active = $this->observations()->where('status', '!=', ObservationSchedule::STATUS_CANCELLED)->get();

        if ($active->isEmpty()) {
            $new = self::STATUS_PENDING;
        } elseif ($active->every(fn ($o) => $o->status === ObservationSchedule::STATUS_COMPLETED)) {
            $new = self::STATUS_COMPLETED;
        } else {
            $new = self::STATUS_SCHEDULED;
        }

        if ($new !== $this->status) {
            $this->update(['status' => $new]);
        }
    }
}
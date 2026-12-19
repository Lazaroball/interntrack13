<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $school_name
 * @property int|null $max_slots
 * @property string $school_type
 * @property string|null $address
 * @property string|null $principal_name
 * @property string|null $contact_number
 * @property string|null $email
 * @property string|null $moa_file
 * @property string|null $moa_status
 * @property \Illuminate\Support\Carbon|null $moa_started_at
 * @property \Illuminate\Support\Carbon|null $moa_expires_at
 * @property string|null $moa_division
 * @property int|null $available_slots
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int|null $radius_meters
 * @property-read int $occupied_slots
 * @property-read int $remaining_slots
 * @property-read string $moa_status_display
 */
class PartnerSchool extends Model
{
    use HasFactory, SoftDeletes;

    /** The only school types the coordinator can choose. */
    public const TYPES = ['Private School', 'Elementary School', 'Secondary School'];

    protected $fillable = [
        'school_name',
        'max_slots',
        'school_type',
        'address',
        'principal_name',
        'contact_number',
        'email',
        'moa_file',
        'moa_status',
        'moa_started_at',
        'moa_expires_at',
        'moa_division',
        'available_slots',
        'latitude',
        'longitude',
        'radius_meters',
    ];

    protected $casts = [
        'available_slots' => 'integer',
        'max_slots'       => 'integer',
        'radius_meters'   => 'integer',
        'latitude'        => 'decimal:8',
        'longitude'       => 'decimal:8',
        'moa_started_at'  => 'date',
        'moa_expires_at'  => 'date',
    ];

    /**
     * Computed attributes that must be present in array/JSON output
     * (the index page reads them through @json($partnerSchools)).
     */
    protected $appends = [
        'occupied_slots',
        'remaining_slots',
        'moa_status_display',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function deployments()
    {
        return $this->hasMany(Deployment::class);
    }

    /** The one Cooperating Teacher of this school (if an account exists). */
    public function cooperatingTeacher()
    {
        return $this->hasOne(CooperatingTeacher::class);
    }

    /** Reports (CT and head) tied to this school. */
    public function reports()
    {
        return $this->hasMany(HeadUnavailabilityReport::class, 'partner_school_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Slot Management
    |--------------------------------------------------------------------------
    */

    public function getOccupiedSlotsAttribute(): int
    {
        if (array_key_exists('occupied_slots', $this->attributes)) {
            return (int) $this->attributes['occupied_slots'];
        }

        return $this->deployments()
            ->where('status', 'deployed')
            ->count();
    }

    public function getRemainingSlotsAttribute(): int
    {
        $remaining = ($this->available_slots ?? 0) - $this->occupied_slots;

        return max(0, $remaining);
    }

    /** Students deployed here right now, counted fresh from the database. */
    public function deployedCount(?int $exceptDeploymentId = null): int
    {
        return $this->deployments()
            ->where('status', 'deployed')
            ->when($exceptDeploymentId, fn ($q) => $q->where('id', '!=', $exceptDeploymentId))
            ->count();
    }

    /** Free slots right now, counted fresh (never below 0). */
    public function freeSlots(?int $exceptDeploymentId = null): int
    {
        return max(0, (int) ($this->available_slots ?? 0) - $this->deployedCount($exceptDeploymentId));
    }

    /**
     * The deployed students who no longer fit when the school has only $newSlots slots:
     * the most recently deployed ones, as many as the school is over.
     */
    public function affectedDeployments(int $newSlots)
    {
        $over = $this->deployedCount() - max(0, $newSlots);

        if ($over <= 0) {
            return $this->deployments()->whereRaw('1 = 0')->get();
        }

        return $this->deployments()
            ->with('student')
            ->where('status', 'deployed')
            ->orderByDesc('deployment_date')
            ->orderByDesc('id')
            ->limit($over)
            ->get();
    }

    public function isFull(): bool
    {
        return $this->remaining_slots <= 0;
    }

    /*
    |--------------------------------------------------------------------------
    | MOA Management
    |--------------------------------------------------------------------------
    */

    /** An MOA with no expiration date cannot be verified, so it counts as expired. */
    public function isMoaExpired(): bool
    {
        if (! $this->moa_expires_at) {
            return true;
        }

        return $this->moa_expires_at->isPast();
    }

    /** Active status, both dates set, already started and not expired. */
    public function hasValidMoa(): bool
    {
        if ($this->moa_status !== 'active') {
            return false;
        }

        if (! $this->moa_started_at || ! $this->moa_expires_at) {
            return false;
        }

        if ($this->moa_started_at->isFuture()) {
            return false;
        }

        return $this->moa_expires_at->isFuture();
    }

    /** active | expired | renewal_needed */
    public function getMoaStatusDisplayAttribute(): string
    {
        if ($this->moa_status !== 'active' || ! $this->moa_started_at) {
            return 'renewal_needed';
        }

        if ($this->isMoaExpired()) {
            return 'expired';
        }

        return 'active';
    }

    /** A school can take new interns when its MOA is valid and it has free slots. */
    public function canAcceptNewInterns(): bool
    {
        return $this->hasValidMoa() && ! $this->isFull();
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One Cooperating Teacher (CT) per partner school.
 * Reviews the attendance of the students deployed at that school.
 */
class CooperatingTeacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'partner_school_id',
        'first_name',
        'middle_name',
        'last_name',
        'position',
        'contact_number',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** withTrashed: a soft-deleted school must not break the CT's pages. */
    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class)->withTrashed();
    }

    public function reports()
    {
        return $this->hasMany(HeadUnavailabilityReport::class, 'cooperating_teacher_id');
    }

    /** Every deployment ever made at this CT's school. */
    public function deployments()
    {
        return $this->hasMany(Deployment::class, 'partner_school_id', 'partner_school_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes / Accessors
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    public function getFullNameAttribute(): string
    {
        return trim(
            $this->first_name . ' ' .
            ($this->middle_name ? $this->middle_name . ' ' : '') .
            $this->last_name
        );
    }

    /*
    |--------------------------------------------------------------------------
    | What this CT can see
    |--------------------------------------------------------------------------
    */

    /** Approved, not completed, not cancelled deployments at this school. */
    public function activeDeployments(): Builder
    {
        return Deployment::deployed()
            ->whereNull('completed_at')
            ->where('partner_school_id', $this->partner_school_id);
    }

    /** Students currently deployed at this school. */
    public function studentsQuery(): Builder
    {
        return Student::query()
            ->whereNull('archived_at')
            ->whereIn('id', $this->activeDeployments()->select('student_id'));
    }

    /** Every attendance entry made at this school (history included). */
    public function logsQuery(): Builder
    {
        return DailyLog::query()->whereIn(
            'deployment_id',
            Deployment::where('partner_school_id', $this->partner_school_id)->select('id')
        );
    }

    public function servesStudent(Student $student): bool
    {
        return $this->studentsQuery()->whereKey($student->id)->exists();
    }

    public function servesLog(DailyLog $log): bool
    {
        return $this->logsQuery()->whereKey($log->id)->exists();
    }
}
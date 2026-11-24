<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The date a school's Field Study form opens for its Cooperating Teacher. */
class FieldStudyFormSchedule extends Model
{
    protected $fillable = ['partner_school_id', 'opens_on', 'supervisor_id'];

    protected $casts = ['opens_on' => 'date'];

    public function supervisor()
    {
        return $this->belongsTo(Supervisor::class);
    }

    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class)->withTrashed();
    }

    public static function forSchool(?int $partnerSchoolId): ?self
    {
        return $partnerSchoolId
            ? static::where('partner_school_id', $partnerSchoolId)->first()
            : null;
    }

    public static function forStudent(Student $student): ?self
    {
        return static::forSchool($student->fieldStudyDeployment?->partner_school_id);
    }

    /** Opens at the start of the date, Philippines time. */
    public function isOpen(): bool
    {
        return $this->opens_on->toDateString() <= now(DailyLog::TZ)->toDateString();
    }
}
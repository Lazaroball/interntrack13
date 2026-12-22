<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The date a school's DTR opens for its Cooperating Teacher (one per school and stage). */
class DtrSchedule extends Model
{
    protected $fillable = ['partner_school_id', 'stage', 'opens_on', 'supervisor_id'];

    protected $casts = ['opens_on' => 'date'];

    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class)->withTrashed();
    }

    public static function forSchool(?int $partnerSchoolId, string $stage): ?self
    {
        return $partnerSchoolId
            ? static::where('partner_school_id', $partnerSchoolId)->where('stage', $stage)->first()
            : null;
    }

    /** Opens at the start of the date, Philippines time. */
    public function isOpen(): bool
    {
        return $this->opens_on->toDateString() <= now(DailyLog::TZ)->toDateString();
    }
}

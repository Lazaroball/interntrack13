<?php

namespace App\Models;

use App\Services\DtrReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A signed Daily Time Record: submitted by the Cooperating Teacher, checked by the stage's reviewer. */
class DtrSubmission extends Model
{
    protected $fillable = [
        'student_id', 'stage', 'partner_school_id', 'cooperating_teacher_id', 'cooperating_teacher_user_id',
        'cooperating_teacher_name', 'total_hours', 'days', 'teacher_signature_path', 'form_photo_path',
        'photo_captured_at', 'submitted_at', 'confirmed_at', 'confirmed_by_name', 'confirmed_by_role',
        'validated_hours', 'returned_at', 'return_reason', 'returned_by_name',
    ];

    protected $casts = [
        'total_hours'       => 'decimal:2',
        'validated_hours'   => 'decimal:2',
        'photo_captured_at' => 'datetime',
        'submitted_at'      => 'datetime',
        'confirmed_at'      => 'datetime',
        'returned_at'       => 'datetime',
    ];

    /** Who checks the DTR of each stage. The other one can only view. */
    public const CHECKER = [
        'Field Study' => 'supervising_teacher',
        'Internship'  => 'coordinator',
    ];

    public static function checkerFor(string $stage): string
    {
        return self::CHECKER[$stage] ?? 'coordinator';
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class);
    }

    public function scopeAwaiting($q)
    {
        return $q->whereNotNull('submitted_at')->whereNull('confirmed_at')->whereNull('returned_at');
    }

    public function scopeReturned($q)
    {
        return $q->whereNull('confirmed_at')->whereNotNull('returned_at');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function isReturned(): bool
    {
        return ! $this->isConfirmed() && $this->returned_at !== null;
    }

    public function getStatusAttribute(): string
    {
        return $this->isConfirmed() ? 'confirmed' : ($this->isReturned() ? 'returned' : 'pending');
    }

    public function getStatusLabelAttribute(): string
    {
        return ['confirmed' => 'Hours validated', 'returned' => 'Returned', 'pending' => 'Waiting for check'][$this->status];
    }

    public function hasSignedForm(): bool
    {
        return filled($this->teacher_signature_path) || filled($this->form_photo_path);
    }

    /** The counted hours of this student and stage right now. */
    public function currentHours(): float
    {
        return DtrReport::countedHours($this->student, $this->stage);
    }

    /** The hours changed after the teacher signed (a log was added, removed or corrected). */
    public function isOutdated(): bool
    {
        return abs($this->currentHours() - (float) $this->total_hours) > 0.009;
    }

    public function signatureDataUrl(): ?string
    {
        if (! $this->teacher_signature_path || ! Storage::disk('local')->exists($this->teacher_signature_path)) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode(Storage::disk('local')->get($this->teacher_signature_path));
    }

    public static function forStudent(Student $student, string $stage): ?self
    {
        return static::where('student_id', $student->id)->where('stage', $stage)->first();
    }
}

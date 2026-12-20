<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FieldStudySchoolGrade extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'deployment_id',
        'supervisor_id',
        'cooperating_teacher_id',
        'cooperating_teacher_user_id',
        'cooperating_teacher_name',
        'cooperating_school',
        'principal_name',
        'school_grade',
        'form_photo_path',
        'photo_captured_at',
        'remarks',
        'submitted_at',
        'confirmed_at',
        'confirmed_by',
        'returned_at',
        'returned_by',
        'return_reason',
    ];

    protected $casts = [
        'school_grade'      => 'decimal:2',
        'photo_captured_at' => 'datetime',
        'submitted_at'      => 'datetime',
        'confirmed_at'      => 'datetime',
        'returned_at'       => 'datetime',
    ];

    /** Once the coordinator confirms, nobody can change or delete the form. */
    protected static function booted(): void
    {
        static::updating(function (self $g) {
            if ($g->getOriginal('confirmed_at') !== null) {
                throw new DomainException('This grading form is confirmed and can no longer be changed.');
            }
        });

        static::deleting(function (self $g) {
            if ($g->confirmed_at !== null) {
                throw new DomainException('This grading form is confirmed and can no longer be deleted.');
            }
        });
    }

    public function student()            { return $this->belongsTo(Student::class); }
    public function supervisor()         { return $this->belongsTo(Supervisor::class); }
    public function deployment()         { return $this->belongsTo(Deployment::class); }
    public function cooperatingTeacher() { return $this->belongsTo(CooperatingTeacher::class); }
    public function confirmer()          { return $this->belongsTo(Coordinator::class, 'confirmed_by'); }
    public function returner()           { return $this->belongsTo(Coordinator::class, 'returned_by'); }
    public function stConfirmer()        { return $this->belongsTo(SupervisingTeacher::class, 'confirmed_by_supervising_teacher_id'); }
    public function stReturner()         { return $this->belongsTo(SupervisingTeacher::class, 'returned_by_supervising_teacher_id'); }

    /** Who confirmed / returned: the Supervising Teacher (now) or a coordinator (older forms). */
    public function getConfirmerNameAttribute(): ?string
    {
        return $this->stConfirmer?->full_name ?? $this->confirmer?->full_name;
    }

    public function getReturnerNameAttribute(): ?string
    {
        return $this->stReturner?->full_name ?? $this->returner?->full_name;
    }

    /** Submitted by the CT, waiting for the coordinator (not confirmed, not returned). */
    public function scopeAwaitingConfirmation($query)
    {
        return $query->whereNotNull('submitted_at')
            ->whereNull('confirmed_at')
            ->whereNull('returned_at');
    }

    /** Sent back to the CT for changes and not resubmitted yet. */
    public function scopeReturned($query)
    {
        return $query->whereNotNull('submitted_at')
            ->whereNull('confirmed_at')
            ->whereNotNull('returned_at');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function isReturned(): bool
    {
        return $this->returned_at !== null && $this->confirmed_at === null;
    }

    /** The on-screen evaluation form of this student (signed by the teacher and the principal). */
    public function ctEvaluation()
    {
        return $this->hasOne(CtEvaluation::class, 'student_id', 'student_id');
    }

    /** Has the signed form: the digital evaluation form, or (older forms) a photo of the paper form. */
    public function hasSignedForm(): bool
    {
        return ! empty($this->form_photo_path)
            || $this->ctEvaluation()->whereNotNull('submitted_at')
                ->whereNotNull('teacher_signature_path')->whereNotNull('principal_signature_path')->exists();
    }

    /** Submitted together with the signed form. */
    public function isComplete(): bool
    {
        return $this->submitted_at !== null
            && $this->school_grade !== null
            && $this->hasSignedForm();
    }
}
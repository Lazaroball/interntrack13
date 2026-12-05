<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;

/** Append-only audit trail for the school grading form. */
class FieldStudySchoolGradeRevision extends Model
{
    public const ACTIONS = [
        'submitted'                => 'Submitted by the Cooperating Teacher',
        'edited_by_teacher'        => 'Edited by the Cooperating Teacher',
        'deleted_by_teacher'       => 'Deleted by the Cooperating Teacher',
        'returned_by_coordinator'  => 'Returned for changes by the coordinator',
        'returned_by_supervising_teacher' => 'Returned for changes by the Supervising Teacher',
        'confirmed_by_supervising_teacher' => 'Confirmed by the Supervising Teacher',
        'resubmitted_by_teacher'   => 'Fixed and resubmitted by the Cooperating Teacher',
        'confirmed'                => 'Confirmed by the coordinator',
        // Old action, kept so earlier history still reads correctly.
        'corrected_by_coordinator' => 'Corrected and confirmed by the coordinator',
    ];

    protected $fillable = [
        'student_id', 'grade_id', 'action',
        'old_grade', 'new_grade', 'old_remarks', 'new_remarks',
        'old_photo_path', 'new_photo_path', 'reason',
        'changed_by_user_id', 'changed_by_name', 'changed_by_role',
    ];

    protected $casts = [
        'old_grade' => 'decimal:2',
        'new_grade' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('History cannot be changed.'));
        static::deleting(fn () => throw new DomainException('History cannot be deleted.'));
    }

    public static function log(FieldStudySchoolGrade $form, string $action, array $extra = []): self
    {
        $user = auth()->user();

        return static::create(array_merge([
            'student_id'         => $form->student_id,
            'grade_id'           => $form->id,
            'action'             => $action,
            'changed_by_user_id' => $user?->id,
            'changed_by_name'    => $user?->name,
            'changed_by_role'    => $user?->role,
        ], $extra));
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }
}
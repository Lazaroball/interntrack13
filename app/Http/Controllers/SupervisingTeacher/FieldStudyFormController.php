<?php

namespace App\Http\Controllers\SupervisingTeacher;

use App\Http\Controllers\Coordinator\FieldStudyFormReviewController;
use App\Http\Controllers\SupervisingTeacher\Concerns\CurrentSupervisingTeacher;
use App\Models\Student;
use Illuminate\Http\Request;

/**
 * The Cooperating Teacher's Field Study 2 grading form, for the Supervising Teacher's programs:
 * check the encoded grade against the photo, then confirm it or return it for changes.
 */
class FieldStudyFormController extends FieldStudyFormReviewController
{
    use CurrentSupervisingTeacher;

    protected function rp(): string
    {
        return 'supervising-teacher.field-study-forms';
    }

    protected function canReview(): bool
    {
        return true;
    }

    protected function viewContext(?Student $student = null): array
    {
        return [
            'rp'           => $this->rp(),
            'navbar'       => 'supervising-teacher.partials.navbar',
            'roleLabel'    => 'Supervising Teacher',
            'canReview'    => true,
            'viewOnlyNote' => null,
        ];
    }

    protected function reviewer(Request $request): array
    {
        $st = $this->st();

        return [
            'confirm'        => ['confirmed_by' => null, 'confirmed_by_supervising_teacher_id' => $st->id],
            'return'         => ['returned_by' => null, 'returned_by_supervising_teacher_id' => $st->id],
            'by'             => $st->full_name . ' (Supervising Teacher)',
            'confirm_action' => 'confirmed_by_supervising_teacher',
            'return_action'  => 'returned_by_supervising_teacher',
        ];
    }
}

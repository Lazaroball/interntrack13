<?php

namespace App\Http\Controllers\SupervisingTeacher;

use App\Http\Controllers\Coordinator\ActivityController as CoordinatorActivityController;
use App\Http\Controllers\SupervisingTeacher\Concerns\CurrentSupervisingTeacher;
use App\Models\Student;
use Illuminate\Http\Request;

/**
 * Activity grading for the Supervising Teacher's programs.
 *  - Field Study 1 and 2: grades (same pages as the coordinator used to).
 *  - Internship: view only (the coordinator grades).
 * The coordinator still creates the activities and sets their dates.
 */
class ActivityController extends CoordinatorActivityController
{
    use CurrentSupervisingTeacher;

    protected function rp(): string
    {
        return 'supervising-teacher.activities';
    }

    protected function canGrade(string $stage): bool
    {
        return $stage === 'Field Study';
    }

    protected function graderFill(Request $request, bool $forSubmission = false): array
    {
        $id = $this->st()->id;

        return $forSubmission
            ? ['reviewed_by_supervising_teacher_id' => $id]
            : ['checked_by_supervising_teacher_id' => $id];
    }

    protected function viewContext(string $stage, ?Student $student = null): array
    {
        return [
            'rp'            => $this->rp(),
            'canGrade'      => $this->canGrade($stage),
            'navbar'        => 'supervising-teacher.partials.navbar',
            'roleLabel'     => 'Supervising Teacher',
            'isCoordinator' => false,
            'viewOnlyNote'  => $this->canGrade($stage) ? null : 'View only. Internship activities are graded by the coordinator.',
        ];
    }

    /** Only the coordinator adds activities. */
    public function storeExtra(Request $request, Student $student)
    {
        abort(403, 'Only the coordinator adds activities.');
    }
}

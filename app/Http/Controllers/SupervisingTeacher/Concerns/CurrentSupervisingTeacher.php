<?php

namespace App\Http\Controllers\SupervisingTeacher\Concerns;

use App\Models\Student;
use App\Models\SupervisingTeacher;

/** The logged-in Supervising Teacher, and the "own programs only" rule. */
trait CurrentSupervisingTeacher
{
    protected ?SupervisingTeacher $currentSt = null;

    protected function st(): SupervisingTeacher
    {
        if ($this->currentSt) {
            return $this->currentSt;
        }

        $st = auth()->user()?->supervisingTeacher;

        abort_unless($st, 403, 'No Supervising Teacher profile found for this account.');

        $st->loadMissing('programs');

        return $this->currentSt = $st;
    }

    /** Only students of this teacher's programs (another program = "not found"). */
    protected function scopeStudents($query)
    {
        return $query->whereIn('students.program', $this->st()->programList());
    }

    protected function authorizeStudent(Student $student): void
    {
        abort_unless($this->st()->handles($student), 404);
    }
}

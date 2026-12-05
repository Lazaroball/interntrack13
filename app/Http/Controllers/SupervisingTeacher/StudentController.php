<?php

namespace App\Http\Controllers\SupervisingTeacher;

use App\Http\Controllers\ProgramHead\ProgramHeadStudentController;
use App\Http\Controllers\SupervisingTeacher\Concerns\CurrentSupervisingTeacher;
use Illuminate\Http\Request;

/**
 * Students of the Supervising Teacher's programs (read only): profile, requirements,
 * activities and grades. Same pages as the Program Head, limited to these programs.
 */
class StudentController extends ProgramHeadStudentController
{
    use CurrentSupervisingTeacher;

    protected function head()
    {
        return $this->st();
    }

    private function context(): array
    {
        return ['sp' => 'supervising-teacher', 'roleLabel' => 'Supervising Teacher'];
    }

    public function index(Request $request)
    {
        return parent::index($request)->with($this->context());
    }

    public function show($studentId)
    {
        return parent::show($studentId)->with($this->context());
    }
}

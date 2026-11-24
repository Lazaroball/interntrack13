<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Support\Facades\Auth;

class StudentGradeController extends Controller
{
    /**
     * GET /student/grades
     * Read-only. Shows only what the coordinator has released:
     *  Field Study : FS1 after the coordinator clears it, FS2 after the coordinator
     *                confirms the Cooperating Teacher form.
     *  Internship  : after the coordinator confirms the final evaluation.
     */
    public function index()
    {
        $student = Student::where('user_id', Auth::id())->first();

        abort_unless($student !== null, 403, 'No student profile found for this account.');

        $grades = $student->gradesForStudent();

        if ($grades === null) {
            return redirect()
                ->route('student.dashboard')
                ->with('error', 'Your grades are not available yet. They appear after your coordinator releases them.');
        }

        return view('student.grades.index', [
            'student' => $student,
            'grades'  => $grades,
        ]);
    }
}
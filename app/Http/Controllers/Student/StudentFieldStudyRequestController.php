<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\FieldStudyRequest;
use App\Models\Student;
use Illuminate\Http\Request;

class StudentFieldStudyRequestController extends Controller
{
    /**
     * Submit a request to officially complete Field Study.
     */
    public function store(Request $request)
    {
        $student = Student::where('user_id', $request->user()->id)->firstOrFail();

        $required = (int) config('ojt.required_hours.field_study');

        // Full hours only: 59 minutes of a 1 hour requirement does not count.
        abort_unless(
            Student::reached($student->field_study_hours, $required),
            422,
            "You must complete {$required} Field Study hour(s) before requesting completion."
        );

        // Do not allow another request after Field Study is officially completed.
        abort_if(
            $student->field_study_completed_at !== null,
            422,
            'Your Field Study has already been officially completed.'
        );

        // Prevent duplicate pending requests.
        $pendingRequestExists = FieldStudyRequest::where('student_id', $student->id)
            ->where('status', 'pending')
            ->exists();

        abort_if(
            $pendingRequestExists,
            422,
            'You already have a pending Field Study completion request.'
        );

        FieldStudyRequest::create([
            'student_id'           => $student->id,
            'requested_hours'      => $required,
            'status'               => 'pending',
            'supervisor_approval'  => false,
            'coordinator_approval' => false,
        ]);

        return back()->with(
            'success',
            'Your Field Study completion request has been submitted for approval.'
        );
    }
}
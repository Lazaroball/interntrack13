<?php

namespace App\Http\Controllers;

use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\StagePeriod;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentDeploymentController extends Controller
{
    // TODO: move to a settings table when you add term management.
    private const SEMESTER = '1st Semester';

    private function resolveProgram(Student $student): string
    {
        return $student->is_internship_unlocked
            ? 'Internship'
            : 'Field Study';
    }

    private function blockReason(Student $student, string $program): ?string
    {
        if ($program === 'Internship') {
            if ($student->internship_completed_at) {
                return 'Your Internship is already completed.';
            }

            if (! $student->can_select_internship_school) {
                return 'Your initial Internship requirements must be accepted by the coordinator before you can choose a school.';
            }

            return null;
        }

        if ($student->field_study_completed_at) {
            return 'Your Field Study is already completed.';
        }

        if ($student->field_study_status !== 'accepted') {
            return 'Your Field Study requirements must be accepted by the coordinator before you can choose a school.';
        }

        return null;
    }

    private function requirementsRoute(string $program): string
    {
        return $program === 'Internship'
            ? 'student.internship.requirements'
            : 'student.field-study.requirements';
    }

    /** The student's open (not completed, not cancelled) deployment for this program. */
    private function existingDeployment(Student $student, string $program): ?Deployment
    {
        return Deployment::where('student_id', $student->id)
            ->where('program', $program)
            ->where('status', '!=', 'cancelled')
            ->whereNull('completed_at')
            ->latest('id')
            ->first();
    }

    public function index()
    {
        $student = Auth::user()?->student;

        if (! $student) {
            abort(404, 'Student profile not found.');
        }

        $program = $this->resolveProgram($student);

        if (! $student->can_see_select_school) {
            $reason = $this->blockReason($student, $program);

            return redirect()
                ->route($this->requirementsRoute($program))
                ->with($reason ? 'error' : 'success', $reason ?? 'Your deployment is already approved.');
        }

        $blockReason        = $this->blockReason($student, $program);
        $existingDeployment = $this->existingDeployment($student, $program);

       $partnerSchools = PartnerSchool::orderBy('school_name')->get();

        return view(
            'student.deployment.select-school',
            compact(
                'student',
                'partnerSchools',
                'existingDeployment',
                'program',
                'blockReason'
            )
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'partner_school_id' => ['required', 'exists:partner_schools,id'],
        ]);

        $student = Auth::user()?->student;

        if (! $student) {
            return back()->with('error', 'Student profile not found.');
        }

        $program = $this->resolveProgram($student);

        if ($reason = $this->blockReason($student, $program)) {
            return back()->with('error', $reason);
        }

        $existing = $this->existingDeployment($student, $program);

        if ($existing && ! is_null($existing->supervisor_id)) {
            return back()->with(
                'error',
                'Your deployment request has already been processed by the coordinator and cannot be modified.'
            );
        }

        $school = PartnerSchool::findOrFail($validated['partner_school_id']);

        if (! $school->canAcceptNewInterns()) {
            return back()->with(
                'error',
                'That partner school is not currently available. Please choose another school.'
            );
        }

        if ($existing) {
            $existing->update(['partner_school_id' => $school->id]);
        } else {
            Deployment::create([
                'student_id'        => $student->id,
                'partner_school_id' => $school->id,
                'program'           => $program,
                'school_year'       => StagePeriod::currentSchoolYear(),
                'semester'          => self::SEMESTER,
                'status'            => 'pending',
            ]);
        }

        return redirect()
            ->route($this->requirementsRoute($program))
            ->with('success', 'Your preferred partner school has been submitted. Please wait for your coordinator to approve your deployment.');
    }
}
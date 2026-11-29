<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class StudentDashboardController extends Controller
{
    /**
     * GET /student/dashboard
     */
    public function index(): View
    {
        $student = Student::with([
            'user',
            'preferredPartnerSchool',
        ])->where('user_id', Auth::id())->first();

        abort_unless($student !== null, 403, 'No student profile found for this account.');

        $fieldStudyRequired = (int) config('ojt.required_hours.field_study');
        $internshipRequired = (int) config('ojt.required_hours.internship');

        $fieldStudyProgress = Student::percent($student->field_study_hours, $fieldStudyRequired);
        $internshipProgress = Student::percent($student->internship_hours, $internshipRequired);

        $deployment = $student->deployments()
            ->with(['partnerSchool', 'supervisor'])
            ->where('program', $student->active_stage)
            ->where('status', '!=', 'cancelled')
            ->whereNull('completed_at')
            ->latest('id')
            ->first();

        $isDeployed = $deployment !== null
            && (bool) $deployment->is_approved
            && $deployment->deployment_date !== null;

        $isDeploymentPending = $deployment !== null && ! $isDeployed;

        $deploymentInfo = $deployment ? [
            'id'              => $deployment->id,
            'status'          => $isDeployed ? $deployment->status : 'pending',
            'program'         => $deployment->program,
            'school_year'     => $deployment->school_year,
            'semester'        => $deployment->semester,
            'deployment_date' => $deployment->deployment_date,
            'completed_at'    => $deployment->completed_at,
            'remarks'         => $deployment->remarks,
            'is_approved'     => $deployment->is_approved,
            'partner_school'  => $deployment->partnerSchool->school_name ?? null,
            'supervisor_name' => $deployment->supervisor->full_name ?? null,
        ] : null;

        $preferredPartnerSchool = $deployment?->partnerSchool ?? $student->preferredPartnerSchool;

        $isFieldStudyEligible = $student->field_study_status === 'accepted';

        return view('student.dashboard', [
            'student' => $student,

            'fieldStudy' => [
                'hours_completed'  => (float) $student->field_study_hours,
                'hours_required'   => $fieldStudyRequired,
                'progress_percent' => $fieldStudyProgress,
            ],

            'internship' => [
                'hours_completed'  => (float) $student->internship_hours,
                'hours_required'   => $internshipRequired,
                'progress_percent' => $internshipProgress,
            ],

            'internshipStatus'          => $student->internship_status,
            'internshipStatusLabel'     => $student->internship_status_label,
            'canSelectInternshipSchool' => $student->can_select_internship_school,
            'hasCompletedFieldStudy'    => $student->has_completed_field_study,
            'coordinatorPassed'         => $student->internship_coordinator_passed_at !== null,
            'supervisorPassed'          => $student->internship_supervisor_passed_at !== null,
            'isInternshipValid'         => $student->is_internship_valid,

            'isEligible'             => $isFieldStudyEligible,
            'isDeploymentPending'    => $isDeploymentPending,
            'isDeployed'             => $isDeployed,
            'currentDeployment'      => $isDeployed ? $deploymentInfo : null,
            'preferredPartnerSchool' => $preferredPartnerSchool,
        ]);
    }
}
<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class StudentDashboardController extends Controller
{
    protected int $fieldStudyRequiredHours = 600;
    protected int $internshipRequiredHours = 600;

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

        $fieldStudyProgress = $this->calculateProgressPercentage(
            $student->field_study_hours,
            $this->fieldStudyRequiredHours
        );

        $internshipProgress = $this->calculateProgressPercentage(
            $student->internship_hours,
            $this->internshipRequiredHours
        );

        /*
        |----------------------------------------------------------------------
        | Deployment (this student's stage only)
        |----------------------------------------------------------------------
        | A school the student only selected is PENDING.
        | It becomes DEPLOYED only after the coordinator approves it and sets
        | the deployment date (same rule as the Requirements page).
        */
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

        // The school the student picked (pending or approved) comes first.
        $preferredPartnerSchool = $deployment?->partnerSchool ?? $student->preferredPartnerSchool;

        // Field Study eligibility follows the coordinator acceptance workflow.
        $isFieldStudyEligible = $student->field_study_status === 'accepted';

        return view('student.dashboard', [
            'student' => $student,

            'fieldStudy' => [
                'hours_completed'  => $student->field_study_hours,
                'hours_required'   => $this->fieldStudyRequiredHours,
                'progress_percent' => $fieldStudyProgress,
            ],

            'internship' => [
                'hours_completed'  => $student->internship_hours,
                'hours_required'   => $this->internshipRequiredHours,
                'progress_percent' => $internshipProgress,
            ],

            // Internship stage state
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

    protected function calculateProgressPercentage(?int $completed, int $required): int
    {
        if ($required <= 0) {
            return 0;
        }

        $percentage = (int) round((($completed ?? 0) / $required) * 100);

        return min($percentage, 100);
    }
}
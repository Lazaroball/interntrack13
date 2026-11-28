<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Models\Student;
use App\Models\ObservationSchedule;
use App\Models\Supervisor;
use App\Models\SurpriseVisitRequest;
use Illuminate\Http\Request;

class SupervisorDashboardController extends Controller
{
    public function index(Request $request)
    {
        $supervisor = Supervisor::where('user_id', $request->user()->id)->firstOrFail();

        /*
        |--------------------------------------------------------------------------
        | Assigned students (one number, split by program)
        |--------------------------------------------------------------------------
        */

        $openDeployments = $supervisor->deployments()
            ->with(['student.fieldStudySchoolGrade', 'partnerSchool'])
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->get()
            ->filter(fn ($d) => $d->student);

        $assignedTotal      = $openDeployments->count();
        $fieldStudyCount    = $openDeployments->where('program', 'Field Study')->count();
        $internshipCount    = $openDeployments->where('program', 'Internship')->count();

        /*
        |--------------------------------------------------------------------------
        | Needs action
        |--------------------------------------------------------------------------
        */

        $today = now()->toDateString();

        // Scheduled observations whose date has passed and were never completed.
        $overdueObservations = ObservationSchedule::where('supervisor_id', $supervisor->id)
            ->scheduled()
            ->whereDate('observation_date', '<', $today)
            ->count();

        // Completed Internship final observations that have no evaluation yet.
        // (internship() excludes surprise visits, which are not graded.)
        $evaluationsToStart = ObservationSchedule::where('supervisor_id', $supervisor->id)
            ->internship()
            ->completed()
            ->whereDoesntHave('evaluation')
            ->count();

        // Saved evaluations that are not confirmed (still editable).
        $draftEvaluations = Evaluation::where('supervisor_id', $supervisor->id)
            ->whereNull('confirmed_at')
            ->count();

        // Field Study 2 students still missing the school grading form.
        $fieldStudyFormsToSubmit = $openDeployments
            ->where('program', 'Field Study')
            ->filter(fn ($d) => $d->student->field_study_1_completed_at !== null)
            ->filter(fn ($d) => ! $d->student->fieldStudySchoolGrade?->submitted_at)
            ->count();

        // Internship Passing Requests: the coordinator passed, waiting for this supervisor's final pass.
        $pendingInternshipPasses = Student::awaitingSupervisorPass($supervisor->id)->count();

        // Surprise visits the coordinator asked for and the supervisor has not scheduled yet.
        $pendingSurpriseVisits = SurpriseVisitRequest::where('supervisor_id', $supervisor->id)
            ->pending()
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Upcoming observations (next 5)
        |--------------------------------------------------------------------------
        */

        $upcomingObservations = ObservationSchedule::with('student')
            ->where('supervisor_id', $supervisor->id)
            ->scheduled()
            ->whereDate('observation_date', '>=', $today)
            ->orderBy('observation_date')
            ->orderBy('observation_time')
            ->limit(5)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Results (confirmed evaluations: final grade + Passed / Failed)
        |--------------------------------------------------------------------------
        */

        $confirmed = Evaluation::where('supervisor_id', $supervisor->id)
            ->whereNotNull('confirmed_at');

        $passedCount = (clone $confirmed)->where('result', Evaluation::RESULT_PASSED)->count();
        $failedCount = (clone $confirmed)->where('result', Evaluation::RESULT_FAILED)->count();

        $latestResults = Evaluation::with('student')
            ->where('supervisor_id', $supervisor->id)
            ->whereNotNull('confirmed_at')
            ->latest('confirmed_at')
            ->limit(5)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Surprise visit history (completed Field Study visits and Internship surprise visits)
        |--------------------------------------------------------------------------
        */

        $recentVisits = ObservationSchedule::with('student')
            ->where('supervisor_id', $supervisor->id)
            ->where(fn ($q) => $q->where('program', ObservationSchedule::PROGRAM_FIELD_STUDY)
                                  ->orWhere('is_surprise', true))
            ->completed()
            ->latest('completed_at')
            ->limit(5)
            ->get();

        $needsActionTotal = $overdueObservations
            + $evaluationsToStart
            + $draftEvaluations
            + $fieldStudyFormsToSubmit
            + $pendingInternshipPasses
            + $pendingSurpriseVisits;

        return view('supervisor.dashboard', compact(
            'supervisor',
            'assignedTotal',
            'fieldStudyCount',
            'internshipCount',
            'overdueObservations',
            'evaluationsToStart',
            'draftEvaluations',
            'fieldStudyFormsToSubmit',
            'pendingInternshipPasses',
            'pendingSurpriseVisits',
            'needsActionTotal',
            'upcomingObservations',
            'passedCount',
            'failedCount',
            'latestResults',
            'recentVisits'
        ));
    }
}
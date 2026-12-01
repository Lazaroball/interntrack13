<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Deployment;
use App\Models\HeadUnavailabilityReport;
use App\Models\PartnerSchool;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\StagePeriod;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class CoordinatorDashboardController extends Controller
{
    public function index()
    {
        $user        = Auth::user();
        $coordinator = $user->coordinator;

        // ── Deployment counts (one student = one count) ──
        $deployment = $this->deploymentCounts();

        $stats = [
            'total_students'        => Student::whereNull('archived_at')->count(),
            'partner_schools'       => PartnerSchool::count(),
            'pending_deployments'   => $deployment['pending'],
            'active_deployments'    => $deployment['deployed'],
            'completed_deployments' => $deployment['completed'],
            'deployment_total'      => $deployment['total'],
            'requirements_complete' => $this->requirementsCompleteCount(),
            'active_supervisors'    => User::where('role', 'supervisor')
                ->where('status', true)
                ->count(),
        ];

        $reviewQueue     = $this->reviewQueue(8);
        $recentlyChecked = $this->recentlyChecked(8);
        $academicYear    = StagePeriod::currentSchoolYear();
        $openHeadReports = HeadUnavailabilityReport::headUnavailable()->open()->count();

        $recentActivity = ActivityLog::with('user')
            ->latest()
            ->take(10)
            ->get();

        $restorableSchoolIds = PartnerSchool::onlyTrashed()
            ->pluck('id')
            ->all();

        $recentActivity->each(function ($log) use ($restorableSchoolIds) {
            $log->is_restorable =
                $log->module === 'Partner Schools'
                && $log->action === 'Deleted'
                && $log->subject_id !== null
                && in_array((int) $log->subject_id, $restorableSchoolIds, true);
        });

        return view('coordinator.dashboard', compact(
            'user',
            'coordinator',
            'stats',
            'reviewQueue',
            'recentlyChecked',
            'recentActivity',
            'academicYear',
            'openHeadReports'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Deployment counts: each student's latest non-cancelled deployment
    |--------------------------------------------------------------------------
    */
    private function deploymentCounts(): array
    {
        $latestIds = Deployment::query()
            ->where('status', '!=', 'cancelled')
            ->whereHas('student', fn ($q) => $q->whereNull('archived_at'))
            ->selectRaw('MAX(id) as id')
            ->groupBy('student_id')
            ->pluck('id');

        $counts = Deployment::whereIn('id', $latestIds)
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $pending   = (int) ($counts['pending'] ?? 0);
        $deployed  = (int) ($counts['deployed'] ?? 0);
        $completed = (int) ($counts['completed'] ?? 0);

        return [
            'pending'   => $pending,
            'deployed'  => $deployed,
            'completed' => $completed,
            'total'     => $pending + $deployed + $completed,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Required initial definitions, grouped by stage
    |--------------------------------------------------------------------------
    */
    private function requiredInitialDefinitions(): Collection
    {
        return RequirementDefinition::active()
            ->where('is_required', true)
            ->initial()
            ->get(['id', 'stage', 'student_id'])
            ->groupBy('stage');
    }

    private function requiredIdsFor(Collection $byStage, string $stage, int $studentId): Collection
    {
        return $byStage->get($stage, collect())
            ->filter(fn ($d) => $d->student_id === null || (int) $d->student_id === $studentId)
            ->pluck('id')
            ->values();
    }

    /*
    |--------------------------------------------------------------------------
    | "Requirements Complete"
    |--------------------------------------------------------------------------
    */
    private function requirementsCompleteCount(): int
    {
        $requiredByStage = $this->requiredInitialDefinitions();

        $students = Student::whereNull('archived_at')
            ->get(['id', 'program_type', 'internship_status']);

        $approvedByStudent = Requirement::where('status', Requirement::STATUS_APPROVED)
            ->whereNull('week_number')
            ->whereIn('student_id', $students->pluck('id'))
            ->get(['student_id', 'requirement_definition_id'])
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->pluck('requirement_definition_id')->unique());

        $complete = 0;

        foreach ($students as $student) {
            $isInternship = $student->is_internship_track;
            $stage    = $isInternship ? 'Internship' : 'Field Study';
            $required = $this->requiredIdsFor($requiredByStage, $stage, $student->id);

            if ($required->isEmpty()) {
                $complete++;
                continue;
            }

            $approved = $approvedByStudent->get($student->id, collect());

            if ($required->diff($approved)->isEmpty()) {
                $complete++;
            }
        }

        return $complete;
    }

    /*
    |--------------------------------------------------------------------------
    | Review queue: INITIAL documents only
    |--------------------------------------------------------------------------
    */
    private function reviewQueue(int $limit = 8): Collection
    {
        $waiting = Requirement::needsReview()
            ->whereNull('week_number')
            ->whereHas('student', fn ($q) => $q->whereNull('archived_at'))
            ->with('requirementDefinition:id,stage')
            ->get(['id', 'student_id', 'requirement_definition_id', 'status', 'submitted_at']);

        if ($waiting->isEmpty()) {
            return collect();
        }

        $students = Student::whereIn('id', $waiting->pluck('student_id')->unique())
            ->get()
            ->keyBy('id');

        $requiredByStage = $this->requiredInitialDefinitions();

        $approvedByStudent = Requirement::whereIn('student_id', $students->keys())
            ->where('status', Requirement::STATUS_APPROVED)
            ->whereNull('week_number')
            ->get(['student_id', 'requirement_definition_id'])
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->pluck('requirement_definition_id')->unique());

        return $waiting
            ->filter(fn ($doc) => $doc->requirementDefinition !== null)
            ->groupBy(fn ($doc) => $doc->student_id . '|' . $doc->requirementDefinition->stage)
            ->map(function ($docs) use ($students, $requiredByStage, $approvedByStudent) {
                $oldest    = $docs->sortBy(fn ($d) => $d->submitted_at?->timestamp ?? PHP_INT_MAX)->first();
                $studentId = (int) $oldest->student_id;
                $stage     = $oldest->requirementDefinition->stage;
                $student   = $students->get($studentId);

                if (! $student) {
                    return null;
                }

                $statusColumn = $stage === 'Internship' ? 'internship_status' : 'field_study_status';

                if ($student->{$statusColumn} === 'accepted') {
                    return null;
                }

                if ($stage === 'Internship' && $student->internship_status === 'locked') {
                    return null;
                }

                $required = $this->requiredIdsFor($requiredByStage, $stage, $studentId);
                $total    = $required->count();
                $approved = $approvedByStudent->get($studentId, collect())->intersect($required)->count();

                if ($total > 0 && $approved >= $total) {
                    return null;
                }

                return (object) [
                    'student'       => $student,
                    'stage'         => $stage,
                    'approved'      => $approved,
                    'required'      => $total,
                    'percent'       => $total > 0 ? (int) round(($approved / $total) * 100) : 0,
                    'to_review'     => $docs->count(),
                    'resubmitted'   => $docs->where('status', Requirement::STATUS_RESUBMITTED)->count(),
                    'waiting_since' => $oldest->submitted_at,
                ];
            })
            ->filter()
            ->sortBy(fn ($i) => $i->waiting_since?->timestamp ?? PHP_INT_MAX)
            ->take($limit)
            ->values();
    }
    /*
|--------------------------------------------------------------------------
| Recently checked: INITIAL documents the coordinator approved or rejected
|--------------------------------------------------------------------------
*/
private function recentlyChecked(int $limit = 8): Collection
{
    $checked = Requirement::whereIn('status', [
            Requirement::STATUS_APPROVED,
            Requirement::STATUS_REJECTED,
        ])
        ->whereNull('week_number')
        ->whereNotNull('reviewed_at')
        ->whereHas('student', fn ($q) => $q->whereNull('archived_at'))
        ->with(['student', 'requirementDefinition:id,stage', 'reviewer'])
        ->latest('reviewed_at')
        ->limit(300)
        ->get();

    return $checked
        ->filter(fn ($doc) => $doc->requirementDefinition !== null && $doc->student !== null)
        ->groupBy(fn ($doc) => $doc->student_id . '|' . $doc->requirementDefinition->stage)
        ->map(function ($docs) {
            $latest   = $docs->first(); // already newest first
            $reviewer = $latest->reviewer;

            return (object) [
                'student'       => $latest->student,
                'stage'         => $latest->requirementDefinition->stage,
                'approved'      => $docs->where('status', Requirement::STATUS_APPROVED)->count(),
                'rejected'      => $docs->where('status', Requirement::STATUS_REJECTED)->count(),
                'checked_at'    => $latest->reviewed_at,
                'checked_by'    => $reviewer
                    ? trim(($reviewer->first_name ?? '') . ' ' . ($reviewer->last_name ?? ''))
                    : null,
            ];
        })
        ->sortByDesc(fn ($i) => $i->checked_at?->timestamp ?? 0)
        ->take($limit)
        ->values();
}
}
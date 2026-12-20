<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\Student;
use DomainException;
use Illuminate\Http\Request;

class StudentManagementController extends Controller
{
    /**
     * Display student management page.
     */
    public function index(Request $request)
    {
        $query = Student::with([
            'user',
            'deployment',
            'deployment.partnerSchool',
            'deployment.supervisor',
            'deployment.coordinator',
        ]);

        if ($request->filled('search')) {
            $search = trim($request->search);

            $query->where(function ($q) use ($search) {
                $q->where('student_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhereRaw(
                        "CONCAT(first_name,' ',last_name) LIKE ?",
                        ["%{$search}%"]
                    );
            });
        }

        if ($request->filled('program')) {
            $query->where('program', $request->program);
        }

        if ($request->filled('program_type')) {
            $query->where('program_type', $request->program_type);
        }

        if ($request->filled('block')) {
            $query->where('block', $request->block);
        }

        if ($request->filled('internship_status')) {
            $query->where('internship_status', $request->internship_status);
        }

        if (
            $request->filled('is_eligible')
            && in_array($request->is_eligible, ['1', '0'])
        ) {
            $query->where('is_eligible', $request->is_eligible);
        }

        // Deployment state is derived from supervisor_id / completed_at
        // (same rules as the Deployments page), NOT from deployments.status.
        $query->completion($request->input('completion'));

        if ($request->filled('deployment_status')) {
            match ($request->deployment_status) {
                'not_deployed'
                    => $query->whereDoesntHave('deployments'),

                'pending'
                    => $query->whereHas('deployments', fn ($d) => $d->whereNull('supervisor_id')),

                'deployed'
                    => $query->whereHas('deployments', fn ($d) => $d
                        ->whereNotNull('supervisor_id')
                        ->whereNull('completed_at')),

                'completed'
                    => $query->whereHas('deployments', fn ($d) => $d->whereNotNull('completed_at')),

                default => null,
            };
        }

        match ($request->get('sort', 'newest')) {
            'oldest'
                => $query->oldest(),

            'alphabetical'
                => $query
                    ->orderBy('last_name')
                    ->orderBy('first_name'),

            'student_number'
                => $query->orderBy('student_number'),

            default
                => $query->latest(),
        };

        $students = $query
            ->paginate(10)
            ->withQueryString();

        $programs = Student::whereNotNull('program')
            ->where('program', '!=', '')
            ->distinct()
            ->orderBy('program')
            ->pluck('program');

        $programTypes = [
            'Field Study',
            'Internship',
        ];

        $internshipStatuses = [
            'locked',
            'pending_review',
            'requirements_incomplete',
            'accepted',
            'rejected',
        ];

        $blocks = Student::query()
            ->select('block')
            ->whereNotNull('block')
            ->where('block', '!=', '')
            ->distinct()
            ->orderBy('block')
            ->pluck('block');

        $deploymentStatuses = [
            'not_deployed',
            'pending',
            'deployed',
            'completed',
        ];

        // Hour targets (single place to change them: config/ojt.php)
        $fieldStudyTarget = (int) config('ojt.required_hours.field_study');
        $internshipTarget = (int) config('ojt.required_hours.internship');

        $counts = [
            'total'
                => Student::count(),

            'field_study'
                => Student::where('program_type', 'Field Study')->count(),

            'internship'
                => Student::where('program_type', 'Internship')->count(),

            'internship_valid'
                => Student::whereNotNull('internship_completed_at')->count(),

            'eligible'
                => Student::where('is_eligible', true)->count(),

            'pending_requirements'
                => Student::where('is_eligible', false)->count(),

            'deployed'
                => Student::whereHas('deployments', fn ($d) => $d
                    ->whereNotNull('supervisor_id')
                    ->whereNull('completed_at')
                )->count(),
        ];

        return view(
            'coordinator.students.index',
            compact(
                'students',
                'programs',
                'programTypes',
                'internshipStatuses',
                'blocks',
                'deploymentStatuses',
                'counts',
                'fieldStudyTarget',
                'internshipTarget'
            )
        );
    }

    /**
     * Display a single student's profile.
     */
    public function show(Student $student)
    {
        return view('coordinator.students.show', \App\Support\StudentProfileData::for($student) + ['role' => 'coordinator']);
    }

    /**
     * Does the student have an approved, still-open deployment for this program?
     */
    private function hasActiveDeployment(Student $student, string $program): bool
    {
        return $student->deployments()
            ->where('program', $program)
            ->whereNotNull('supervisor_id')
            ->whereNull('completed_at')
            ->exists();
    }

    /**
     * Mark Field Study 1 as done. This unlocks Field Study 2 for the student.
     * Field Study 1 and 2 share ONE deployment, so nothing is closed here.
     */
    public function completeFieldStudy1(Request $request, Student $student)
    {
        if ($student->field_study_completed_at) {
            return back()->with('error', 'Field Study is already completed.');
        }

        if ($student->field_study_1_completed_at) {
            return back()->with('error', 'Field Study 1 is already marked as done.');
        }

        if (! $this->hasActiveDeployment($student, 'Field Study')) {
            return back()->with('error', 'This student has no active Field Study deployment.');
        }

        try {
            $student->markFieldStudy1Completed();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = 'Field Study 1 marked as done. Field Study 2 is now unlocked for the student.';

        return $request->boolean('from_grades')
            ? back()->with('success', $message)
            : redirect()->route('coordinator.students.show', $student)->with('success', $message);
    }

    public function completeFieldStudy(Request $request, Student $student)
    {
        if ($student->field_study_completed_at) {
            return back()->with('error', 'Field Study is already marked as passed.');
        }

        if (! $this->hasActiveDeployment($student, 'Field Study')) {
            return back()->with('error', 'This student has no active Field Study deployment to complete.');
        }

        try {
            $student->markFieldStudyCompleted();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = 'Field Study marked as passed.';

        return $request->boolean('from_grades')
            ? back()->with('success', $message)
            : redirect()->route('coordinator.students.show', $student)->with('success', $message);
    }

    /**
     * Coordinator "Pass" for the Internship. Allowed only when both the supervisor and
     * the coordinator confirmed the evaluation and the final grade passed.
     * This does NOT complete the Internship. It sends the Internship Passing Request
     * to the supervisor, whose pass is the final one.
     */
    public function passInternship(Student $student)
    {
        $coordinator = auth()->user()->coordinator;

        abort_unless($coordinator, 403, 'No coordinator profile found for this account.');

        if ($student->internship_completed_at) {
            return back()->with('error', 'This student has already completed the Internship.');
        }

        if ($student->internship_coordinator_passed_at) {
            return back()->with('error', 'The Internship Passing Request was already sent to the supervisor.');
        }

        try {
            $student->passInternshipAsCoordinator($coordinator->id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Internship Passing Request sent to the supervisor. The Internship is completed once the supervisor passes the student.');
    }
}
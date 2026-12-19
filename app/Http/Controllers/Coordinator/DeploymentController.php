<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\Supervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class DeploymentController extends Controller
{
    /**
     * Deployment Dashboard
     */
    public function index(Request $request)
    {
        $deploymentQuery = fn () => $this->applyFilters(
            Deployment::with(['student', 'partnerSchool', 'supervisor']),
            $request
        );

        $waitingDeployments = $deploymentQuery()
            ->waiting()
            ->latest()
            ->paginate(10, ['*'], 'waiting_page')
            ->withQueryString();

        $currentDeployments = $deploymentQuery()
            ->deployed()
            ->whereNull('completed_at')
            ->latest('deployment_date')
            ->paginate(10, ['*'], 'current_page')
            ->withQueryString();

        $completedDeployments = $deploymentQuery()
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->paginate(10, ['*'], 'completed_page')
            ->withQueryString();

        $cancelledDeployments = $deploymentQuery()
            ->where('status', 'cancelled')
            ->latest('updated_at')
            ->paginate(10, ['*'], 'cancelled_page')
            ->withQueryString();

        $partnerSchools = PartnerSchool::orderBy('school_name')->get();

        $supervisors = Supervisor::orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $schoolYears = Deployment::select('school_year')
            ->distinct()
            ->orderByDesc('school_year')
            ->pluck('school_year');

        // Deployment TYPE
        $programs = ['Field Study', 'Internship'];

        // Student PROGRAM and BLOCK
        [$studentPrograms, $blocks] = $this->studentFilterOptions();

        // Students per partner school (open deployments only), following the other filters.
        $countRequest = clone $request;
        $countRequest->merge(['partner_school_id' => null]);

        $schoolCounts = $this->applyFilters(Deployment::open(), $countRequest)
            ->selectRaw('partner_school_id,
                count(distinct student_id) as total,
                count(distinct case when supervisor_id is null then student_id end) as pending')
            ->groupBy('partner_school_id')
            ->get()
            ->keyBy('partner_school_id');

        return view('coordinator.deployments.index', compact(
            'waitingDeployments',
            'currentDeployments',
            'completedDeployments',
            'cancelledDeployments',
            'partnerSchools',
            'supervisors',
            'schoolYears',
            'programs',
            'studentPrograms',
            'blocks',
            'schoolCounts'
        ));
    }

    /**
     * Show Manual Deployment Form.
     *
     * Only students who are eligible for a deployment are listed:
     *  - Field Study: accepted, not yet completed
     *  - Internship:  initial requirements accepted, not yet completed
     * ...and who don't already have an open deployment.
     */
    public function create(Request $request)
    {
        $selectedStudent = null;

        if ($request->filled('student_id')) {
            $selectedStudent = Student::find($request->student_id);
        }

        $students = Student::query()
            ->whereDoesntHave('deployments', fn ($q) => $q->open())
            ->where(function ($q) {
                $q->where(fn ($fs) => $fs
                        ->where('field_study_status', 'accepted')
                        ->whereNull('field_study_completed_at')
                        ->where('internship_status', 'locked'))
                  ->orWhere(fn ($in) => $in
                        ->where('internship_status', 'accepted')
                        ->whereNull('internship_completed_at'));
            })
            ->when(
                $request->filled('student_program'),
                fn ($q) => $q->where('program', $request->student_program)
            )
            ->when(
                $request->filled('block'),
                function ($q) use ($request) {
                    $request->block === 'none'
                        ? $q->where(fn ($b) => $b->whereNull('block')->orWhere('block', ''))
                        : $q->where('block', $request->block);
                }
            )
            ->orderBy('program')
            ->orderBy('block')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        // Which deployment type each listed student is eligible for.
        $eligibleProgram = $students->mapWithKeys(fn ($s) => [
            $s->id => $s->internship_status === 'accepted' ? 'Internship' : 'Field Study',
        ]);

        $partnerSchools = PartnerSchool::orderBy('school_name')->get();

        $supervisors = Supervisor::orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $programs = ['Field Study', 'Internship'];

        [$studentPrograms, $blocks] = $this->studentFilterOptions();

        return view('coordinator.deployments.create', compact(
            'students',
            'selectedStudent',
            'eligibleProgram',
            'partnerSchools',
            'supervisors',
            'programs',
            'studentPrograms',
            'blocks'
        ));
    }

    /**
     * Store a Manually Deployed Student.
     *
     * A student may have one Field Study AND one Internship deployment.
     * Duplicates of the same program are blocked by eligibilityError().
     * Field Study 1 and 2 share this one deployment.
     *
     * If a supervisor is chosen the student is deployed right away
     * (deployment_date = now). Otherwise the deployment waits for approval.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_id'        => ['required', 'exists:students,id'],
            'partner_school_id' => ['required', 'exists:partner_schools,id'],
            'supervisor_id'     => ['nullable', 'exists:supervisors,id'],
            'program'           => ['required', 'in:Field Study,Internship'],
            'school_year'       => ['required', 'string', 'max:20'],
            'semester'          => ['required', 'string', 'in:1st Semester,2nd Semester,Summer'],
            'remarks'           => ['nullable', 'string', 'max:1000'],
        ]);

        $student = Student::findOrFail($validated['student_id']);

        if ($error = $this->eligibilityError($student, $validated['program'])) {
            return back()->withInput()->withErrors(['student_id' => $error]);
        }

        $supervisorId = $validated['supervisor_id'] ?? null;

        // A deployed student takes a slot, so a full school is refused (checked under a lock).
        $error      = null;
        $deployment = DB::transaction(function () use ($validated, $student, $supervisorId, &$error) {
            $school = PartnerSchool::lockForUpdate()->findOrFail($validated['partner_school_id']);

            if ($supervisorId && ($error = $this->slotError($school))) {
                return null;
            }

            return Deployment::create([
                'student_id'        => $student->id,
                'partner_school_id' => $school->id,
                'supervisor_id'     => $supervisorId,
                'program'           => $validated['program'],
                'school_year'       => $validated['school_year'],
                'semester'          => $validated['semester'],
                'status'            => $supervisorId ? 'deployed' : 'pending',
                'remarks'           => $validated['remarks'] ?? null,
                'coordinator_id'    => optional(auth()->user()->coordinator)->id,
                'deployment_date'   => $supervisorId ? now() : null,
            ]);
        });

        if (! $deployment) {
            return back()->withInput()->withErrors(['partner_school_id' => $error]);
        }

        return redirect()
            ->route('coordinator.deployments.show', $deployment->id)
            ->with('success', 'Student manually deployed successfully.');
    }

    public function show(Deployment $deployment)
    {
        $deployment->load(['student', 'partnerSchool', 'supervisor']);

        return view('coordinator.deployments.show', compact('deployment'));
    }

    public function edit(Deployment $deployment)
    {
        $deployment->load(['student', 'partnerSchool', 'supervisor']);

        $partnerSchools = PartnerSchool::orderBy('school_name')->get();

        $supervisors = Supervisor::orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view(
            'coordinator.deployments.edit',
            compact('deployment', 'partnerSchools', 'supervisors')
        );
    }

    /**
     * Update Deployment.
     */
    public function update(Request $request, Deployment $deployment)
    {
        $validated = $request->validate([
            'partner_school_id' => ['required', 'exists:partner_schools,id'],
            'supervisor_id'     => ['nullable', 'exists:supervisors,id'],
            'program'           => ['required', 'in:Field Study,Internship'],
            'remarks'           => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['program'] !== $deployment->program) {
            return back()->withInput()->withErrors([
                'program' => 'The deployment type cannot be changed. Cancel this deployment and create a new one instead.',
            ]);
        }

        abort_if(
            $deployment->completed_at || $deployment->status === 'cancelled',
            422,
            'A completed or cancelled deployment cannot be edited.'
        );

        // Attendance and evaluations belong to the deployment, so they would move
        // to the new school with it. Once records exist, changing the school means
        // cancelling and deploying the student again.
        if ((int) $validated['partner_school_id'] !== (int) $deployment->partner_school_id
            && $this->hasRecords($deployment)) {
            return back()->withInput()->withErrors([
                'partner_school_id' => 'This deployment already has attendance or evaluation records. Cancel it and deploy the student again to change the school.',
            ]);
        }

        $supervisorId = $validated['supervisor_id'] ?? null;

        // Becoming deployed (or moving a deployed student to another school) needs a free slot there.
        $error = null;

        DB::transaction(function () use ($validated, $deployment, $supervisorId, &$error) {
            $school = PartnerSchool::lockForUpdate()->findOrFail($validated['partner_school_id']);

            $alreadyHere = $deployment->status === 'deployed'
                && (int) $deployment->partner_school_id === (int) $school->id;

            if ($supervisorId && ! $alreadyHere && ($error = $this->slotError($school, $deployment->id))) {
                return;
            }

            $deployment->update([
                'partner_school_id' => $school->id,
                'supervisor_id'     => $supervisorId,
                'remarks'           => $validated['remarks'] ?? null,
                'coordinator_id'    => optional(auth()->user()->coordinator)->id,
                'deployment_date'   => $deployment->deployment_date
                    ?? ($supervisorId ? now() : null),
                'status'            => $supervisorId ? 'deployed' : 'pending',
            ]);
        });

        if ($error) {
            return back()->withInput()->withErrors(['partner_school_id' => $error]);
        }

        return redirect()
            ->route('coordinator.deployments.index')
            ->with('success', 'Deployment updated successfully.');
    }

    /**
     * Approve selected deployments.
     */
    public function approveSelected(Request $request)
    {
        $validated = $request->validate([
            'deployment_ids'   => ['required', 'array', 'min:1'],
            'deployment_ids.*' => ['exists:deployments,id'],
            'supervisor_id'    => ['required', 'exists:supervisors,id'],
        ]);

        $deployments = Deployment::whereIn('id', $validated['deployment_ids'])
            ->waiting()
            ->get();

        $result = $this->approveDeployments($deployments, (int) $validated['supervisor_id']);

        return $this->approvalResponse($result, 'Selected deployments approved successfully.');
    }

    /**
     * Approve all waiting deployments.
     */
    public function approveAll(Request $request)
    {
        $validated = $request->validate([
            'supervisor_id' => ['required', 'exists:supervisors,id'],
        ]);

        $deployments = $this->applyFilters(Deployment::waiting(), $request)->get();

        $result = $this->approveDeployments($deployments, (int) $validated['supervisor_id']);

        return $this->approvalResponse($result, 'All waiting deployments approved successfully.');
    }

    /**
     * Reassign supervisor for several already-deployed students.
     *
     * Each deployment is saved one by one (not with a single bulk query) so the
     * new supervisor's notification fires.
     */
    public function bulkUpdateSupervisor(Request $request)
    {
        $validated = $request->validate([
            'deployment_ids'   => ['required', 'array', 'min:1'],
            'deployment_ids.*' => ['exists:deployments,id'],
            'supervisor_id'    => ['required', 'exists:supervisors,id'],
        ]);

        Deployment::whereIn('id', $validated['deployment_ids'])
            ->deployed()
            ->whereNull('completed_at')
            ->get()
            ->each(fn (Deployment $deployment) => $deployment->update([
                'supervisor_id' => $validated['supervisor_id'],
            ]));

        return redirect()
            ->route('coordinator.deployments.index')
            ->with('success', 'Supervisor updated for the selected students.');
    }

    /**
     * Assign / change the supervisor of ONE deployment.
     * (Route: deployments.update-supervisor)
     */
    public function updateSupervisor(Request $request, Deployment $deployment)
    {
        $validated = $request->validate([
            'supervisor_id' => ['required', 'exists:supervisors,id'],
        ]);

        if ($deployment->completed_at || $deployment->status === 'cancelled') {
            return back()->with('error', 'A completed or cancelled deployment cannot be changed.');
        }

        $result = $this->approveDeployments(collect([$deployment]), (int) $validated['supervisor_id']);

        if ($result['skipped']) {
            return back()->with('error', $this->fullMessage($result['skipped']));
        }

        return back()->with('success', 'Supervisor updated.');
    }

    /**
     * Cancel a deployment. The student can choose a school again.
     * Approved requirements stay approved.
     * (Route: deployments.cancel)
     */
    public function cancel(Request $request, Deployment $deployment)
    {
        if ($deployment->completed_at) {
            return back()->with('error', 'A completed deployment cannot be cancelled.');
        }

        if ($deployment->status === 'cancelled') {
            return back()->with('error', 'This deployment is already cancelled.');
        }

        $deployment->update(['status' => 'cancelled']);

        // Coming from the student's review page: go back there.
        if ($request->input('from') === 'review') {
            return redirect()
                ->route('coordinator.requirements.review.show', [
                    'student' => $deployment->student_id,
                    'stage'   => $deployment->program,
                ])
                ->with('success', 'Deployment cancelled. The student can choose a school again.');
        }

        return redirect()
            ->route('coordinator.deployments.index')
            ->with('success', 'Deployment cancelled. The student can choose a school again.');
    }

    public function destroy(Deployment $deployment)
    {
        $deployment->delete();

        return redirect()
            ->route('coordinator.deployments.index')
            ->with('success', 'Deployment deleted successfully.');
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Approve deployments with a supervisor.
     *
     * deployment_date is set the first time a deployment is approved.
     * A waiting deployment takes a slot, so it is approved only while its school has a free one
     * (counted under a lock, so two approvals cannot overfill it). Students already deployed only
     * get the new supervisor.
     *
     * @return array{approved:int, skipped:array<string,int>} skipped = school name => students left waiting
     */
    private function approveDeployments($deployments, int $supervisorId): array
    {
        $coordinatorId = optional(auth()->user()->coordinator)->id;
        $approved      = 0;
        $skipped       = [];

        DB::transaction(function () use ($deployments, $supervisorId, $coordinatorId, &$approved, &$skipped) {
            $free = [];

            foreach ($deployments as $deployment) {
                if ($deployment->status === 'deployed') {
                    $deployment->update(['supervisor_id' => $supervisorId, 'coordinator_id' => $coordinatorId]);
                    $approved++;
                    continue;
                }

                $school = PartnerSchool::lockForUpdate()->find($deployment->partner_school_id);

                if (! $school) {
                    continue;
                }

                $free[$school->id] ??= $school->freeSlots();

                if ($free[$school->id] <= 0) {
                    $skipped[$school->school_name] = ($skipped[$school->school_name] ?? 0) + 1;
                    continue;
                }

                $free[$school->id]--;

                $deployment->update([
                    'supervisor_id'   => $supervisorId,
                    'coordinator_id'  => $coordinatorId,
                    'deployment_date' => $deployment->deployment_date ?? now(),
                    'status'          => 'deployed',
                ]);
                $approved++;
            }
        });

        return ['approved' => $approved, 'skipped' => $skipped];
    }

    /** Why a school cannot take one more deployed student, or null when it can. Call under a lock. */
    private function slotError(PartnerSchool $school, ?int $exceptDeploymentId = null): ?string
    {
        if ($school->freeSlots($exceptDeploymentId) > 0) {
            return null;
        }

        return "{$school->school_name} has no free slots ({$school->deployedCount($exceptDeploymentId)} of "
            . (int) $school->available_slots . ' used). Choose another school, or raise its slots on the Partner Schools page.';
    }

    private function fullMessage(array $skipped): string
    {
        $parts = collect($skipped)->map(fn ($n, $name) => "{$n} at {$name}")->implode(', ');

        return "No free slots, so these students stay waiting: {$parts}. Move them to another school or raise the slots first.";
    }

    private function approvalResponse(array $result, string $success)
    {
        if (! $result['skipped']) {
            return redirect()->route('coordinator.deployments.index')->with('success', $success);
        }

        $redirect = redirect()->route('coordinator.deployments.index');

        return $result['approved'] > 0
            ? $redirect->with('success', "{$result['approved']} approved.")->with('error', $this->fullMessage($result['skipped']))
            : $redirect->with('error', $this->fullMessage($result['skipped']));
    }

    /** Does anything (attendance, evaluations, observations, grades) hang on this deployment? */
    private function hasRecords(Deployment $deployment): bool
    {
        foreach ([
            'daily_logs',
            'evaluations',
            'observation_schedules',
            'field_study_school_grades',
            'other_evaluator_results',
        ] as $table) {
            if (DB::table($table)->where('deployment_id', $deployment->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why (if at all) can this student NOT get a deployment of this type?
     * Returns null when allowed.
     */
    private function eligibilityError(Student $student, string $program): ?string
    {
        if ($program === 'Field Study') {
            if ($student->field_study_completed_at) {
                return 'This student has already completed Field Study.';
            }

            if ($student->field_study_status !== 'accepted') {
                return 'This student has not been accepted for Field Study yet.';
            }
        } else {
            if ($student->internship_completed_at) {
                return 'This student has already completed the Internship.';
            }

            if ($student->internship_status !== 'accepted') {
                return "This student's initial Internship requirements have not been accepted yet.";
            }
        }

        $hasOpen = $student->deployments()
            ->where('program', $program)
            ->open()
            ->exists();

        if ($hasOpen) {
            return "This student already has an open {$program} deployment.";
        }

        return null;
    }

    private function applyFilters($query, Request $request)
    {
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->whereHas('student', function ($student) use ($search) {
                    $student
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%");
                })
                ->orWhereHas('partnerSchool', function ($school) use ($search) {
                    $school->where('school_name', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('partner_school_id')) {
            $query->where('partner_school_id', $request->partner_school_id);
        }

        if ($request->filled('school_year')) {
            $query->where('school_year', $request->school_year);
        }

        if ($request->filled('program')) {
            $query->program($request->program);
        }

        if ($request->filled('student_program')) {
            $query->studentProgram($request->student_program);
        }

        if ($request->filled('block')) {
            $query->inBlock($request->block);
        }

        return $query;
    }

    private function studentFilterOptions(): array
    {
        $studentPrograms = Student::whereNotNull('program')
            ->where('program', '!=', '')
            ->distinct()
            ->orderBy('program')
            ->pluck('program');

        $blocks = Student::whereNotNull('block')
            ->where('block', '!=', '')
            ->distinct()
            ->orderBy('block')
            ->pluck('block');

        return [$studentPrograms, $blocks];
    }
}
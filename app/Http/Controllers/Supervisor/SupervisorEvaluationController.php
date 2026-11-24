<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\ObservationSchedule;
use App\Models\Student;
use App\Models\Supervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SupervisorEvaluationController extends Controller
{
    protected array $areaCriterionCaps = [
        ['start' => 1,  'end' => 5,  'max' => 5],
        ['start' => 6,  'end' => 9,  'max' => 5],
        ['start' => 10, 'end' => 19, 'max' => 3],
        ['start' => 20, 'end' => 24, 'max' => 2],
        ['start' => 25, 'end' => 27, 'max' => 5],
    ];

    protected function currentSupervisor(): Supervisor
    {
        $supervisor = Supervisor::where('user_id', Auth::id())->first();

        abort_unless($supervisor !== null, 403, 'No supervisor profile found for this account.');

        return $supervisor;
    }

    protected function openInternshipDeployment(Supervisor $supervisor, int $studentId): Deployment
    {
        $deployment = Deployment::with('partnerSchool')
            ->where('supervisor_id', $supervisor->id)
            ->where('student_id', $studentId)
            ->where('program', 'Internship')
            ->where('status', '!=', 'cancelled')
            ->whereNull('completed_at')
            ->latest('id')
            ->first();

        abort_unless($deployment, 403, 'This student is not assigned to you for Internship.');

        return $deployment;
    }

    protected function isObservationScheduleEvaluable(ObservationSchedule $o, Supervisor $supervisor, int $studentId): bool
    {
        return $o->supervisor_id === $supervisor->id
            && $o->student_id === $studentId
            && $o->program === ObservationSchedule::PROGRAM_INTERNSHIP
            && $o->status === ObservationSchedule::STATUS_COMPLETED;
    }

    protected function assertObservationScheduleIsEvaluable(ObservationSchedule $o, Supervisor $supervisor, int $studentId): void
    {
        abort_unless(
            $o->supervisor_id === $supervisor->id && $o->student_id === $studentId,
            403,
            'This observation schedule does not belong to you and this student.'
        );

        abort_unless(
            $o->program === ObservationSchedule::PROGRAM_INTERNSHIP,
            422,
            'Only the Internship final observation is evaluated. Field Study visits are not graded.'
        );

        abort_unless(
            $o->status === ObservationSchedule::STATUS_COMPLETED,
            422,
            'This observation is not marked as completed yet. Evaluations can only be submitted for completed observations.'
        );
    }

    protected function criterionValidationRules(): array
    {
        $rules = [];

        foreach ($this->areaCriterionCaps as $area) {
            for ($i = $area['start']; $i <= $area['end']; $i++) {
                $rules["criterion_{$i}_score"] = ['required', 'numeric', 'min:0', 'max:' . $area['max']];
            }
        }

        return $rules;
    }

    protected function baseValidationRules(): array
    {
        return array_merge([
            'evaluation_date' => ['required', 'date'],
            'comments'        => ['nullable', 'string'],
        ], $this->criterionValidationRules());
    }

    protected function computeSupervisorTotal(array $validated): float
    {
        $evaluation = new Evaluation();

        foreach ($this->areaCriterionCaps as $area) {
            for ($i = $area['start']; $i <= $area['end']; $i++) {
                $key = "criterion_{$i}_score";
                $evaluation->{$key} = $validated[$key];
            }
        }

        return $evaluation->calculateSupervisorTotal();
    }

    protected function ownedEvaluation(Evaluation $evaluation, Supervisor $supervisor): void
    {
        abort_unless($evaluation->supervisor_id === $supervisor->id, 403);
    }

    public function index()
    {
        $supervisor = $this->currentSupervisor();

        $deployments = Deployment::where('supervisor_id', $supervisor->id)
            ->where('program', 'Internship')
            ->where('status', '!=', 'cancelled')
            ->with(['student', 'partnerSchool'])
            ->get()
            ->filter(fn ($d) => $d->student);

        $rows = $deployments->map(function ($deployment) use ($supervisor) {
            $student = $deployment->student;

            $observationSchedule = ObservationSchedule::where('student_id', $student->id)
                ->where('supervisor_id', $supervisor->id)
                ->internship()
                ->notCancelled()
                ->latest('id')
                ->first();

            $evaluation  = null;
            $isEvaluable = false;

            if ($observationSchedule) {
                $evaluation = Evaluation::where('observation_schedule_id', $observationSchedule->id)
                    ->where('student_id', $student->id)
                    ->where('supervisor_id', $supervisor->id)
                    ->first();

                $isEvaluable = $this->isObservationScheduleEvaluable($observationSchedule, $supervisor, $student->id);
            }

            return [
                'student'             => $student,
                'deployment'          => $deployment,
                'observationSchedule' => $observationSchedule,
                'evaluation'          => $evaluation,
                'isEvaluable'         => $isEvaluable,
                'isLocked'            => $evaluation?->isLocked() ?? false,
                'finalGrade'          => $evaluation?->final_grade,
                'result'              => $evaluation?->result,
            ];
        });

        return view('supervisor.evaluations.index', ['rows' => $rows]);
    }

    public function create(ObservationSchedule $observationSchedule, Student $student)
    {
        $supervisor = $this->currentSupervisor();

        $deployment = $this->openInternshipDeployment($supervisor, $student->id);
        $this->assertObservationScheduleIsEvaluable($observationSchedule, $supervisor, $student->id);

        $existing = Evaluation::where('observation_schedule_id', $observationSchedule->id)
            ->where('student_id', $student->id)
            ->where('supervisor_id', $supervisor->id)
            ->first();

        if ($existing) {
            return $existing->isLocked()
                ? redirect()->route('supervisor.evaluations.show', $existing->id)
                    ->with('info', 'This evaluation is already confirmed and can no longer be edited.')
                : redirect()->route('supervisor.evaluations.edit', $existing->id)
                    ->with('info', 'An evaluation for this observation already exists. You can edit it here.');
        }

        return view('supervisor.evaluations.create', [
            'observationSchedule' => $observationSchedule,
            'student'             => $student,
            'supervisor'          => $supervisor,
            'deployment'          => $deployment,
            'cooperatingSchool'   => $deployment->partnerSchool?->school_name,
            'major'               => $student->program,
            'block'               => $student->block,
            'areaCriterionCaps'   => $this->areaCriterionCaps,
        ]);
    }

    public function store(Request $request)
    {
        $supervisor = $this->currentSupervisor();

        $validated = $request->validate(array_merge($this->baseValidationRules(), [
            'observation_schedule_id' => ['required', 'exists:observation_schedules,id'],
            'student_id'              => ['required', 'exists:students,id'],
        ]));

        $deployment = $this->openInternshipDeployment($supervisor, (int) $validated['student_id']);
        $student    = Student::findOrFail($validated['student_id']);

        $observationSchedule = ObservationSchedule::findOrFail($validated['observation_schedule_id']);

        $this->assertObservationScheduleIsEvaluable($observationSchedule, $supervisor, (int) $validated['student_id']);

        $duplicate = Evaluation::where('observation_schedule_id', $validated['observation_schedule_id'])
            ->where('student_id', $validated['student_id'])
            ->where('supervisor_id', $supervisor->id)
            ->exists();

        if ($duplicate) {
            return back()->withInput()->withErrors([
                'observation_schedule_id' => 'An evaluation for this student and observation schedule already exists. Please edit the existing evaluation instead.',
            ]);
        }

        $supervisorTotal = $this->computeSupervisorTotal($validated);

        $evaluation = DB::transaction(function () use ($validated, $supervisor, $supervisorTotal, $deployment, $student, $observationSchedule) {
            return Evaluation::create(array_merge($validated, [
                'supervisor_id'          => $supervisor->id,
                'deployment_id'          => $deployment->id,
                'block'                  => $observationSchedule->block ?? $student->block,
                'cooperating_school'     => $deployment->partnerSchool?->school_name,
                'major'                  => $student->program,
                'supervisor_total_score' => $supervisorTotal,
            ]));
        });

        return redirect()
            ->route('supervisor.evaluations.show', $evaluation->id)
            ->with('success', 'Evaluation saved. Check the evaluators\' grades, then confirm to send it to the coordinator.');
    }

    public function show(Evaluation $evaluation)
    {
        $supervisor = $this->currentSupervisor();
        $this->ownedEvaluation($evaluation, $supervisor);

        $evaluation->load(['student', 'supervisor', 'observationSchedule', 'otherEvaluatorResults', 'deployment.partnerSchool']);

        return view('supervisor.evaluations.show', [
            'evaluation'        => $evaluation,
            'areaCriterionCaps' => $this->areaCriterionCaps,
            'breakdown'         => $evaluation->breakdown(),
            'isLocked'          => $evaluation->isLocked(),
            'cooperatingSchool' => $evaluation->cooperating_school ?? $evaluation->deployment?->partnerSchool?->school_name,
            'major'             => $evaluation->major ?? $evaluation->student?->program,
        ]);
    }

    public function edit(Evaluation $evaluation)
    {
        $supervisor = $this->currentSupervisor();
        $this->ownedEvaluation($evaluation, $supervisor);

        if ($evaluation->isLocked()) {
            return redirect()
                ->route('supervisor.evaluations.show', $evaluation->id)
                ->with('error', 'This evaluation is confirmed and can no longer be edited.');
        }

        $evaluation->load(['student', 'observationSchedule', 'deployment.partnerSchool']);

        return view('supervisor.evaluations.edit', [
            'evaluation'        => $evaluation,
            'supervisor'        => $supervisor,
            'areaCriterionCaps' => $this->areaCriterionCaps,
            'cooperatingSchool' => $evaluation->cooperating_school ?? $evaluation->deployment?->partnerSchool?->school_name,
            'major'             => $evaluation->major ?? $evaluation->student?->program,
        ]);
    }

    public function update(Request $request, Evaluation $evaluation)
    {
        $supervisor = $this->currentSupervisor();
        $this->ownedEvaluation($evaluation, $supervisor);

        if ($evaluation->isLocked()) {
            return redirect()
                ->route('supervisor.evaluations.show', $evaluation->id)
                ->with('error', 'This evaluation is confirmed and can no longer be edited.');
        }

        $validated = $request->validate($this->baseValidationRules());

        $supervisorTotal = $this->computeSupervisorTotal($validated);

        DB::transaction(function () use ($evaluation, $validated, $supervisorTotal) {
            $evaluation->update(array_merge($validated, ['supervisor_total_score' => $supervisorTotal]));
        });

        return redirect()
            ->route('supervisor.evaluations.show', $evaluation->id)
            ->with('success', 'Evaluation updated successfully.');
    }

    public function review(Request $request, Evaluation $evaluation)
    {
        $supervisor = $this->currentSupervisor();
        $this->ownedEvaluation($evaluation, $supervisor);

        if ($evaluation->isLocked()) {
            return redirect()
                ->route('supervisor.evaluations.show', $evaluation->id)
                ->with('info', 'This evaluation is already confirmed.');
        }

        if (! $evaluation->isComplete()) {
            return redirect()
                ->route('supervisor.evaluations.edit', $evaluation->id)
                ->with('error', 'All 27 criteria must be scored before confirming.');
        }

        $evaluation->load(['student', 'observationSchedule', 'otherEvaluatorResults', 'deployment.partnerSchool']);

        $breakdown    = $evaluation->breakdown();
        $acknowledged = $request->boolean('acknowledged');

        if ($breakdown['others_count'] === 0 && ! $acknowledged) {
            return view('supervisor.evaluations.no-evaluator-warning', ['evaluation' => $evaluation]);
        }

        return view('supervisor.evaluations.review', [
            'evaluation'        => $evaluation,
            'breakdown'         => $breakdown,
            'acknowledged'      => $acknowledged,
            'cooperatingSchool' => $evaluation->cooperating_school ?? $evaluation->deployment?->partnerSchool?->school_name,
            'major'             => $evaluation->major ?? $evaluation->student?->program,
        ]);
    }

    public function confirm(Request $request, Evaluation $evaluation)
    {
        $supervisor = $this->currentSupervisor();
        $this->ownedEvaluation($evaluation, $supervisor);

        $request->validate(['acknowledge_no_others' => ['nullable', 'boolean']]);

        $outcome = DB::transaction(function () use ($evaluation, $request) {
            $locked = Evaluation::whereKey($evaluation->id)->lockForUpdate()->firstOrFail();

            if ($locked->isConfirmed()) {
                return 'already';
            }

            if (! $locked->isComplete()) {
                return 'incomplete';
            }

            $locked->load('otherEvaluatorResults');

            if ($locked->otherEvaluatorResults->isEmpty() && ! $request->boolean('acknowledge_no_others')) {
                return 'needs_ack';
            }

            $locked->confirm($request->user()->id);

            return 'ok';
        });

        return match ($outcome) {
            'already' => redirect()->route('supervisor.evaluations.show', $evaluation->id)
                ->with('info', 'This evaluation was already confirmed.'),

            'incomplete' => redirect()->route('supervisor.evaluations.edit', $evaluation->id)
                ->with('error', 'All 27 criteria must be scored before confirming.'),

            'needs_ack' => redirect()->route('supervisor.evaluations.review', $evaluation->id)
                ->with('error', 'Please confirm that you want to submit without other evaluators.'),

            default => $this->confirmedRedirect($evaluation),
        };
    }

    private function confirmedRedirect(Evaluation $evaluation)
    {
        $evaluation->refresh();

        return redirect()
            ->route('supervisor.evaluations.show', $evaluation->id)
            ->with('success', sprintf(
                'Evaluation confirmed and sent to the coordinator. Demo grade: %s. The student can now see the evaluators\' grades. The final grade is set when the coordinator confirms it.',
                number_format((float) $evaluation->demo_average, 2)
            ));
    }
}
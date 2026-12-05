<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\EvaluationFormVersion;
use App\Models\EvaluationScore;
use App\Models\EvaluatorAccessCode;
use App\Services\EvaluatorProgress;
use App\Models\ObservationSchedule;
use App\Models\Student;
use App\Models\Supervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SupervisorEvaluationController extends Controller
{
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

    /**
     * The Evaluate button opens on the scheduled date of the final observation.
     * There is no separate "complete" step: saving the evaluation completes it.
     */
    protected function isObservationScheduleEvaluable(ObservationSchedule $o, Supervisor $supervisor, int $studentId): bool
    {
        return $o->supervisor_id === $supervisor->id
            && $o->student_id === $studentId
            && $o->is_internship
            && $o->status !== ObservationSchedule::STATUS_CANCELLED
            && $o->isDue();
    }

    protected function assertObservationScheduleIsEvaluable(ObservationSchedule $o, Supervisor $supervisor, int $studentId): void
    {
        abort_unless(
            $o->supervisor_id === $supervisor->id && $o->student_id === $studentId,
            403,
            'This observation schedule does not belong to you and this student.'
        );

        abort_unless(
            $o->is_internship,
            422,
            'Only the Internship Final Observation is evaluated.'
        );

        abort_if(
            $o->status === ObservationSchedule::STATUS_CANCELLED,
            422,
            'This final observation was cancelled. Schedule it again on the Evaluation page.'
        );

        abort_unless(
            $o->isDue(),
            422,
            'The evaluation opens on the final observation date (' . $o->observation_date?->format('M d, Y') . ').'
        );
    }

    /** The published form used for new evaluations. */
    protected function currentForm(): ?EvaluationFormVersion
    {
        return EvaluationFormVersion::current()?->load('areas.criteria');
    }

    /** One rule per question: scores[<criterion id>] between 0 and the area's max. */
    protected function criterionValidationRules(EvaluationFormVersion $form): array
    {
        $rules = ['scores' => ['required', 'array']];

        foreach ($form->loadedAreas() as $area) {
            foreach ($area->criteria as $c) {
                $rules["scores.{$c->id}"] = ['required', 'numeric', 'min:0', 'max:' . (float) $area->max_score];
            }
        }

        return $rules;
    }

    protected function criterionValidationMessages(EvaluationFormVersion $form): array
    {
        $messages = [];
        $n = 0;

        foreach ($form->allCriteria() as $c) {
            $n++;
            $messages["scores.{$c->id}.required"] = "Question {$n} needs a score.";
            $messages["scores.{$c->id}.numeric"]  = "Question {$n} must be a number.";
            $messages["scores.{$c->id}.min"]      = "Question {$n} cannot be below 0.";
            $messages["scores.{$c->id}.max"]      = "Question {$n} is above its maximum score.";
        }

        return $messages;
    }

    protected function baseValidationRules(EvaluationFormVersion $form): array
    {
        return array_merge([
            'evaluation_date' => ['required', 'date'],
            'comments'        => ['nullable', 'string'],
        ], $this->criterionValidationRules($form));
    }

    /** Replace this evaluation's scores with the validated ones, then store the total. */
    protected function saveScores(Evaluation $evaluation, EvaluationFormVersion $form, array $scores): void
    {
        $ids = $form->allCriteria()->pluck('id');

        $evaluation->scores()->whereNotIn('evaluation_form_criterion_id', $ids)->delete();

        foreach ($ids as $id) {
            EvaluationScore::updateOrCreate(
                ['evaluation_id' => $evaluation->id, 'evaluation_form_criterion_id' => $id],
                ['score' => $scores[$id]]
            );
        }

        $evaluation->unsetRelation('scores');
        $evaluation->setRelation('formVersion', $form);

        $evaluation->forceFill(['supervisor_total_score' => $evaluation->calculateSupervisorTotal()])->save();
    }

    protected function ownedEvaluation(Evaluation $evaluation, Supervisor $supervisor): void
    {
        abort_unless($evaluation->supervisor_id === $supervisor->id, 403);
    }

    /** One row per Internship student of this supervisor, with the final observation and evaluation. */
    protected function evaluationRows(Supervisor $supervisor)
    {
        $deployments = Deployment::where('supervisor_id', $supervisor->id)
            ->where('program', 'Internship')
            ->where('status', '!=', 'cancelled')
            ->with(['student', 'partnerSchool'])
            ->latest('id')
            ->get()
            ->filter(fn ($d) => $d->student)
            ->unique('student_id');

        return $deployments->map(function ($deployment) use ($supervisor) {
            $student = $deployment->student;

            $observationSchedule = ObservationSchedule::where('student_id', $student->id)
                ->where('supervisor_id', $supervisor->id)
                ->internship()
                ->notCancelled()
                ->latest('id')
                ->first();

            $evaluation = $observationSchedule
                ? Evaluation::where('observation_schedule_id', $observationSchedule->id)
                    ->where('student_id', $student->id)
                    ->where('supervisor_id', $supervisor->id)
                    ->first()
                : null;

            $isEvaluable = $observationSchedule
                && $this->isObservationScheduleEvaluable($observationSchedule, $supervisor, $student->id);

            // Not scheduled -> Scheduled -> Evaluate -> Saved -> Confirmed
            $stage = match (true) {
                $evaluation?->isLocked()       => 'confirmed',
                $evaluation !== null           => 'saved',
                $observationSchedule === null  => 'not_scheduled',
                $isEvaluable                   => 'evaluate',
                default                        => 'scheduled',
            };

            return [
                'student'             => $student,
                'deployment'          => $deployment,
                'observationSchedule' => $observationSchedule,
                'evaluation'          => $evaluation,
                'isEvaluable'         => $isEvaluable,
                'isLocked'            => $evaluation?->isLocked() ?? false,
                'stage'               => $stage,
                'finalGrade'          => $evaluation?->final_grade,
                'result'              => $evaluation?->result,
            ];
        })->values();
    }

    /** Students still in progress (not confirmed yet). */
    public function index()
    {
        $supervisor = $this->currentSupervisor();

        $all  = $this->evaluationRows($supervisor);
        $rows = $all->reject(fn ($r) => $r['stage'] === 'confirmed')
            ->sortBy(fn ($r) => array_search($r['stage'], ['evaluate', 'saved', 'scheduled', 'not_scheduled'], true))
            ->values();

        // Evaluator codes of upcoming / today's Final Observation sessions (shown with a QR code).
        $sessionCodes = EvaluatorAccessCode::with(['students:id,first_name,last_name', 'profiles'])
            ->where('supervisor_id', $supervisor->id)
            ->whereNotNull('session_date')
            ->usable()
            ->orderBy('session_date')
            ->get();

        $schools = \App\Models\PartnerSchool::withTrashed()
            ->whereIn('id', $sessionCodes->pluck('partner_school_id')->filter())
            ->pluck('school_name', 'id');

        return view('supervisor.evaluations.index', [
            'rows'           => $rows,
            'confirmedCount' => $all->where('stage', 'confirmed')->count(),
            'progress'       => EvaluatorProgress::forStudents($rows->pluck('student.id')),
            'sessionCodes'   => $sessionCodes,
            'schoolNames'    => $schools,
        ]);
    }

    /** Evaluation History: confirmed evaluations. */
    public function history()
    {
        $supervisor = $this->currentSupervisor();

        $rows = $this->evaluationRows($supervisor)
            ->where('stage', 'confirmed')
            ->sortByDesc(fn ($r) => $r['evaluation']->confirmed_at)
            ->values();

        return view('supervisor.evaluations.history', ['rows' => $rows]);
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

        $form = $this->currentForm();

        if (! $form) {
            return redirect()->route('supervisor.evaluation-form.index')
                ->with('error', 'There is no published evaluation form yet. Publish one first.');
        }

        return view('supervisor.evaluations.create', [
            'form'                => $form,
            'observationSchedule' => $observationSchedule,
            'student'             => $student,
            'supervisor'          => $supervisor,
            'deployment'          => $deployment,
            'cooperatingSchool'   => $deployment->partnerSchool?->school_name,
            'major'               => $student->program,
            'block'               => $student->block,
        ]);
    }

    public function store(Request $request)
    {
        $supervisor = $this->currentSupervisor();

        $form = $this->currentForm();

        if (! $form) {
            return redirect()->route('supervisor.evaluation-form.index')
                ->with('error', 'There is no published evaluation form yet. Publish one first.');
        }

        // The form was republished (or updated) while this page was open: its questions changed.
        $sentIds  = array_map('intval', array_keys((array) $request->input('scores', [])));
        $formIds  = $form->allCriteria()->pluck('id')->all();
        $outdated = (int) $request->input('evaluation_form_version_id') !== $form->id
            || array_diff($sentIds, $formIds) !== [];

        if ($outdated) {
            return back()->withInput()->withErrors([
                'evaluation_form_version_id' => 'The evaluation form was updated while you were filling it in. Please reload the page and enter the scores again.',
            ]);
        }

        $validated = $request->validate(array_merge($this->baseValidationRules($form), [
            'observation_schedule_id' => ['required', 'exists:observation_schedules,id'],
            'student_id'              => ['required', 'exists:students,id'],
        ]), $this->criterionValidationMessages($form));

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

        $evaluation = DB::transaction(function () use ($validated, $supervisor, $deployment, $student, $observationSchedule, $form) {
            $evaluation = Evaluation::create([
                'observation_schedule_id'    => $validated['observation_schedule_id'],
                'student_id'                 => $validated['student_id'],
                'evaluation_date'            => $validated['evaluation_date'],
                'comments'                   => $validated['comments'] ?? null,
                'evaluation_form_version_id' => $form->id,
                'supervisor_id'              => $supervisor->id,
                'deployment_id'              => $deployment->id,
                'block'                      => $observationSchedule->block ?? $student->block,
                'cooperating_school'         => $deployment->partnerSchool?->school_name,
                'major'                      => $student->program,
            ]);

            $this->saveScores($evaluation, $form, $validated['scores']);

            // No separate "complete" step: saving the evaluation completes the final observation.
            if ($observationSchedule->status === ObservationSchedule::STATUS_SCHEDULED) {
                $observationSchedule->update([
                    'status'       => ObservationSchedule::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);
            }

            return $evaluation;
        });

        return redirect()
            ->route('supervisor.evaluations.show', $evaluation->id)
            ->with('success', 'Evaluation saved. Check the evaluators\' grades, then confirm to send it to the coordinator.');
    }

    public function show(Evaluation $evaluation)
    {
        $supervisor = $this->currentSupervisor();
        $this->ownedEvaluation($evaluation, $supervisor);

        $evaluation->load(['student', 'supervisor', 'observationSchedule', 'otherEvaluatorResults', 'deployment.partnerSchool', 'formVersion.areas.criteria', 'scores']);

        return view('supervisor.evaluations.show', [
            'evaluation'        => $evaluation,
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

        $evaluation->load(['student', 'observationSchedule', 'deployment.partnerSchool', 'formVersion.areas.criteria', 'scores']);

        abort_unless($evaluation->formVersion, 500, 'This evaluation has no evaluation form.');

        return view('supervisor.evaluations.edit', [
            'evaluation'        => $evaluation,
            'form'              => $evaluation->formVersion,
            'supervisor'        => $supervisor,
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

        // In-progress evaluations keep the form they were started with.
        $form = $evaluation->form();
        abort_unless($form, 500, 'This evaluation has no evaluation form.');

        $validated = $request->validate($this->baseValidationRules($form), $this->criterionValidationMessages($form));

        DB::transaction(function () use ($evaluation, $validated, $form) {
            $evaluation->update([
                'evaluation_date' => $validated['evaluation_date'],
                'comments'        => $validated['comments'] ?? null,
            ]);

            $this->saveScores($evaluation, $form, $validated['scores']);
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
                ->with('error', 'Every question must be scored before confirming.');
        }

        $evaluation->load(['student', 'observationSchedule', 'otherEvaluatorResults', 'deployment.partnerSchool', 'formVersion.areas.criteria', 'scores']);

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
                ->with('error', 'Every question must be scored before confirming.'),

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
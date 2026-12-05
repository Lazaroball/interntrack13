<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Supervisor\Concerns\PicksDeployedStudents;
use App\Models\EvaluatorAccessCode;
use App\Models\ObservationSchedule;
use App\Models\Supervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Internship "Final Observation & Evaluation", managed from the Evaluation page.
 *
 *  Not scheduled -> Scheduled (date & time) -> Evaluate (on the date) -> Saved -> Confirmed
 *
 * There is no "Complete" step: saving the evaluation marks the final observation
 * as done. Reschedule and cancel are possible until the evaluation is saved.
 * One active final observation per student.
 *
 * Scheduling also makes the evaluator code for the session (supervisor + school + date),
 * with a limit for University evaluators and one for Cooperating school evaluators.
 * Reschedule moves the student to the code of the new date; cancel removes the student.
 */
class FinalObservationController extends Controller
{
    use PicksDeployedStudents;

    /** Highest number of evaluators of one kind per session code. */
    const MAX_PER_TYPE = 30;

    /** Owned final observation, still scheduled, no evaluation saved yet. */
    private function changeable(Supervisor $supervisor, ObservationSchedule $observation): ?string
    {
        abort_unless($observation->supervisor_id === $supervisor->id, 403);
        abort_unless($observation->is_internship, 404);

        if ($observation->status !== ObservationSchedule::STATUS_SCHEDULED) {
            return 'This final observation can no longer be changed.';
        }

        if ($observation->evaluation()->exists()) {
            return 'The evaluation is already saved, so the final observation can no longer be changed.';
        }

        return null;
    }

    public function create(Request $request)
    {
        $supervisor = $this->supervisor($request);

        return view('supervisor.observations.create', [
            'students'        => $this->studentOptions($supervisor, ObservationSchedule::PROGRAM_INTERNSHIP, true),
            'surpriseRequest' => null,
            'mode'            => 'final',
        ]);
    }

    public function store(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $validated = $request->validate([
            'partner_school_id' => ['required', 'integer'],
            'major'             => ['required', 'string', 'max:255'],
            'block'             => ['required', 'string', 'max:50'],
            'student_ids'       => ['required', 'array', 'min:1'],
            'student_ids.*'     => ['integer'],
            'observation_date'  => ['required', 'date', 'after_or_equal:today'],
            'observation_time'  => ['required', 'date_format:H:i'],
            'remarks'           => ['nullable', 'string', 'max:2000'],
            'university_evaluators' => ['required', 'integer', 'min:0', 'max:' . self::MAX_PER_TYPE],
            'school_evaluators'     => ['required', 'integer', 'min:0', 'max:' . self::MAX_PER_TYPE],
        ], [
            'partner_school_id.required' => 'Select a partner school.',
            'major.required'             => 'Select a program.',
            'block.required'             => 'Select a block.',
            'student_ids.required'       => 'Select at least one student.',
            'student_ids.min'            => 'Select at least one student.',
            'observation_time.required'  => 'The time is required for the Final Observation.',
        ]);

        $deployments = $this->pickedDeployments(
            $supervisor,
            ObservationSchedule::PROGRAM_INTERNSHIP,
            (int) $validated['partner_school_id'],
            $validated['major'],
            $validated['block'],
            $validated['student_ids']
        );

        if ($deployments->isEmpty()) {
            return back()->withInput()->withErrors([
                'student_ids' => 'None of the selected students match this partner school, program and block.',
            ]);
        }

        if ((int) $validated['university_evaluators'] + (int) $validated['school_evaluators'] < 1) {
            return back()->withInput()->withErrors([
                'university_evaluators' => 'Allow at least one evaluator (University or Cooperating school).',
            ]);
        }

        $created = 0;
        $skipped = 0;
        $code    = null;
        $plain   = null;

        DB::transaction(function () use ($deployments, $supervisor, $validated, &$created, &$skipped, &$code, &$plain) {
            // Inside the transaction, so two clicks cannot create two final observations.
            $already = ObservationSchedule::where('supervisor_id', $supervisor->id)
                ->internship()->notCancelled()->lockForUpdate()
                ->pluck('student_id')->all();

            $scheduledStudents = [];

            foreach ($deployments as $deployment) {
                $student = $deployment->student;

                if (in_array($student->id, $already, true)) {
                    $skipped++;
                    continue;
                }

                ObservationSchedule::create([
                    'student_id'       => $student->id,
                    'supervisor_id'    => $supervisor->id,
                    'deployment_id'    => $deployment->id,
                    'program'          => ObservationSchedule::PROGRAM_INTERNSHIP,
                    'is_surprise'      => false,
                    'block'            => $student->block,
                    'observation_date' => $validated['observation_date'],
                    'observation_time' => $validated['observation_time'],
                    'venue'            => $deployment->partnerSchool?->school_name ?? 'Cooperating school',
                    'remarks'          => $validated['remarks'] ?? null,
                    'status'           => ObservationSchedule::STATUS_SCHEDULED,
                ]);

                $created++;
                $scheduledStudents[] = $student;
            }

            // The evaluator code of this session (school + date). Same code for every block scheduled that day.
            if (! empty($scheduledStudents)) {
                [$code, $plain] = EvaluatorAccessCode::forSession(
                    $supervisor,
                    (int) $validated['partner_school_id'],
                    $validated['observation_date'],
                    collect($scheduledStudents),
                    (int) $validated['university_evaluators'],
                    (int) $validated['school_evaluators']
                );

                // Scheduling again for the same session updates its limits.
                if (! $plain) {
                    $code->setLimits((int) $validated['university_evaluators'], (int) $validated['school_evaluators']);
                }
            }
        });

        if ($created === 0) {
            return back()->withInput()->withErrors([
                'student_ids' => 'All selected students already have a final observation.',
            ]);
        }

        $message = $created . ' final ' . ($created === 1 ? 'observation' : 'observations') . ' scheduled. The Evaluate button and the evaluator code open on the scheduled date.';
        if ($skipped > 0) {
            $message .= " {$skipped} skipped (already scheduled).";
        }

        return redirect()->route('supervisor.evaluations.index')->with('success', $message);
    }

    public function edit(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);

        if ($error = $this->changeable($supervisor, $observation)) {
            return redirect()->route('supervisor.evaluations.index')->with('error', $error);
        }

        $observation->load(['student', 'deployment.partnerSchool']);

        return view('supervisor.observations.edit', [
            'note'        => 'Changing the date moves this student to the evaluator code of the new date.',
            'observation' => $observation,
            'formAction'  => route('supervisor.final-observations.update', $observation),
            'backUrl'     => route('supervisor.evaluations.index'),
            'isFinal'     => true,
        ]);
    }

    /** Reschedule (date, time, remarks). */
    public function update(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);

        if ($error = $this->changeable($supervisor, $observation)) {
            return redirect()->route('supervisor.evaluations.index')->with('error', $error);
        }

        $validated = $request->validate([
            'observation_date' => ['required', 'date', 'after_or_equal:today'],
            'observation_time' => ['required', 'date_format:H:i'],
            'remarks'          => ['nullable', 'string', 'max:2000'],
        ], [
            'observation_time.required' => 'The time is required for the Final Observation.',
        ]);

        $oldDate = $observation->observation_date->toDateString();

        DB::transaction(function () use ($observation, $validated, $supervisor, $oldDate) {
            $observation->update($validated);

            $newDate = $observation->fresh()->observation_date->toDateString();
            $schoolId = (int) ($observation->deployment?->partner_school_id ?? 0);

            if ($newDate === $oldDate || ! $schoolId) {
                return;
            }

            // Keep the limits of the old session code for the new one.
            $old = EvaluatorAccessCode::where('supervisor_id', $supervisor->id)
                ->whereNotNull('session_date')
                ->whereHas('students', fn ($q) => $q->where('students.id', $observation->student_id))
                ->latest('id')->first();

            EvaluatorAccessCode::removeFromSessions($supervisor->id, $observation->student_id);

            EvaluatorAccessCode::forSession(
                $supervisor, $schoolId, $newDate, collect([$observation->student]),
                $old?->max_university_evaluators ?? 1, $old?->max_school_evaluators ?? 3
            );
        });

        return redirect()->route('supervisor.evaluations.index')
            ->with('success', 'Final observation rescheduled for ' . $observation->student?->full_name . '.');
    }

    /** Cancel: the student goes back to "Not scheduled". */
    public function cancel(Request $request, ObservationSchedule $observation)
    {
        $supervisor = $this->supervisor($request);

        if ($error = $this->changeable($supervisor, $observation)) {
            return redirect()->route('supervisor.evaluations.index')->with('error', $error);
        }

        DB::transaction(function () use ($observation, $supervisor) {
            $observation->update(['status' => ObservationSchedule::STATUS_CANCELLED]);

            EvaluatorAccessCode::removeFromSessions($supervisor->id, $observation->student_id);
        });

        return redirect()->route('supervisor.evaluations.index')
            ->with('success', 'Final observation cancelled for ' . $observation->student?->full_name . '. You can schedule it again.');
    }
}

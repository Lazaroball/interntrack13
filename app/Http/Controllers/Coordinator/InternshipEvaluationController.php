<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Coordinator;
use App\Models\Evaluation;
use App\Models\OtherEvaluatorResult;
use App\Models\OtherEvaluatorResultRevision;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The coordinator confirms the final evaluation, corrects evaluator grades against the photo, or reopens. */
class InternshipEvaluationController extends Controller
{
    private function coordinator(Request $request): Coordinator
    {
        $c = Coordinator::where('user_id', $request->user()->id)->first();
        abort_unless($c, 403, 'No coordinator profile found for this account.');

        return $c;
    }

    private function evaluation(Student $student): ?Evaluation
    {
        return Evaluation::where('student_id', $student->id)->latest('id')->first();
    }

    public function confirm(Request $request, Student $student)
    {
        $coordinator = $this->coordinator($request);
        $evaluation  = $this->evaluation($student);

        if (! $evaluation) {
            return back()->with('error', 'The supervisor has not evaluated this student yet.');
        }

        if ($evaluation->isFinal()) {
            return back()->with('error', 'The final evaluation is already confirmed.');
        }

        if ($blocker = $evaluation->finalBlocker()) {
            return back()->with('error', $blocker);
        }

        DB::transaction(fn () => $evaluation->coordinatorConfirm($coordinator->id));

        ActivityLog::record('Confirmed final evaluation', 'Internship', "Confirmed the final Internship evaluation of {$student->full_name}.", $student);

        return back()->with('success', 'Final evaluation confirmed. Final grade: ' . number_format((float) $evaluation->fresh()->final_grade, 2) . '. The student can see it now.');
    }

    public function reopen(Request $request, Student $student)
    {
        $this->coordinator($request);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']],
            ['reason.required' => 'Enter the reason for reopening.']);

        $evaluation = $this->evaluation($student);

        if (! $evaluation || ! $evaluation->isConfirmed()) {
            return back()->with('error', 'There is no confirmed evaluation to reopen.');
        }

        if ($student->internship_completed_at) {
            return back()->with('error', 'The Internship is already completed, so it cannot be reopened.');
        }

        $hadRequest = $student->is_internship_pass_pending;

        DB::transaction(function () use ($evaluation, $student, $data) {
            $evaluation->reopen(trim($data['reason']));
            $student->cancelInternshipPassRequest();
        });

        ActivityLog::record('Reopened evaluation', 'Internship', "Reopened the Internship evaluation of {$student->full_name}: {$data['reason']}", $student);

        return back()->with('success', 'Evaluation reopened. The evaluators can edit their grades and the supervisor must confirm again.'
            . ($hadRequest ? ' The pending completion request to the supervisor was cancelled.' : ''));
    }

    public function correct(Request $request, OtherEvaluatorResult $result)
    {
        $this->coordinator($request);

        $data = $request->validate([
            'grade'  => ['required', 'numeric', 'min:0', 'max:100'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.required' => 'Enter the reason. It stays in the history.']);

        $evaluation = $result->currentEvaluation();

        if ($evaluation?->isFinal()) {
            return back()->with('error', 'The final evaluation is confirmed. Reopen it first to correct a grade.');
        }

        $old = (float) $result->final_grade;
        $new = round((float) $data['grade'], 2);

        if (abs($old - $new) < 0.005) {
            return back()->with('error', 'The grade is the same as the submitted one.');
        }

        DB::transaction(function () use ($result, $evaluation, $old, $new, $data) {
            $result->update(['final_grade' => $new]);

            OtherEvaluatorResultRevision::log($result, 'corrected_by_coordinator', [
                'old_grade' => $old,
                'new_grade' => $new,
                'reason'    => trim($data['reason']),
            ]);

            if ($evaluation && $evaluation->isConfirmed()) {
                $evaluation->recalculate();
            }
        });

        ActivityLog::record('Corrected evaluator grade', 'Internship', "Corrected {$result->evaluator_name}'s grade from " . number_format($old, 2) . ' to ' . number_format($new, 2) . '.', $result->student);

        return back()->with('success', 'Grade corrected. The original stays in the history.');
    }
}
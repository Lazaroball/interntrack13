<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\OtherEvaluatorResult;
use App\Models\OtherEvaluatorResultRevision;
use App\Models\Supervisor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Evaluators submit through their code. The supervisor views and can delete (before confirming). */
class OtherEvaluatorResultController extends Controller
{
    private function supervisor(): Supervisor
    {
        $supervisor = Supervisor::where('user_id', auth()->id())->first();

        abort_unless($supervisor !== null, 403, 'No supervisor profile found for this account.');

        return $supervisor;
    }

    private function authorizeResult(OtherEvaluatorResult $result): ?Evaluation
    {
        $supervisor = $this->supervisor();
        $evaluation = $result->currentEvaluation();

        $ownsEvaluation = $evaluation && $evaluation->supervisor_id === $supervisor->id;
        $ownsDeployment = $result->deployment && $result->deployment->supervisor_id === $supervisor->id;

        abort_unless($ownsEvaluation || $ownsDeployment, 403, 'You are not authorized to manage this result.');

        return $evaluation;
    }

    public function index(Evaluation $evaluation): View
    {
        abort_unless($evaluation->supervisor_id === $this->supervisor()->id, 403, 'You are not authorized to manage results for this evaluation.');

        return view('supervisor.evaluations.other-evaluator-results.index', [
            'evaluation'            => $evaluation->load('student'),
            'otherEvaluatorResults' => $evaluation->otherEvaluatorResults()->latest()->get(),
            'isLocked'              => $evaluation->isLocked(),
        ]);
    }

    public function show(OtherEvaluatorResult $otherEvaluatorResult): JsonResponse
    {
        $this->authorizeResult($otherEvaluatorResult);

        $otherEvaluatorResult->grade_image_url = $otherEvaluatorResult->grade_image_url;

        return response()->json(['success' => true, 'data' => $otherEvaluatorResult]);
    }

    public function destroy(OtherEvaluatorResult $otherEvaluatorResult): JsonResponse
    {
        $evaluation = $this->authorizeResult($otherEvaluatorResult);

        if ($evaluation?->isLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'This evaluation is already confirmed and can no longer be changed.',
            ], 423);
        }

        DB::transaction(function () use ($otherEvaluatorResult) {
            OtherEvaluatorResultRevision::log($otherEvaluatorResult, 'deleted_by_supervisor', [
                'old_grade' => $otherEvaluatorResult->final_grade,
            ]);

            $otherEvaluatorResult->delete();
        });

        return response()->json(['success' => true, 'message' => 'Evaluator result deleted. The evaluator can submit again with the code.']);
    }
}
<?php

namespace App\Services;

use App\Models\Deployment;
use App\Models\EvaluatorAccessCode;
use App\Models\OtherEvaluatorResult;
use Illuminate\Support\Collection;

/**
 * Live evaluator progress per Internship student:
 * how many University / Cooperating school evaluators submitted, out of the code's limits,
 * and who joined the code but has not graded the student yet.
 */
class EvaluatorProgress
{
    /**
     * @param  iterable<int>  $studentIds
     * @return array<int, array>  keyed by student id
     */
    public static function forStudents(iterable $studentIds): array
    {
        $ids = collect($studentIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        // Latest Internship deployment per student: only its results count.
        $deployments = Deployment::where('program', 'Internship')
            ->where('status', '!=', 'cancelled')
            ->whereIn('student_id', $ids)
            ->orderByDesc('id')->get()
            ->unique('student_id')->keyBy('student_id');

        $results = OtherEvaluatorResult::whereIn('student_id', $ids)
            ->whereIn('deployment_id', $deployments->pluck('id'))
            ->orderBy('evaluator_name')
            ->get()
            ->groupBy('student_id');

        // Latest code (not revoked) that includes each student.
        $codes = EvaluatorAccessCode::with(['profiles', 'students:id'])
            ->whereNull('revoked_at')
            ->whereHas('students', fn ($q) => $q->whereIn('students.id', $ids))
            ->orderByDesc('id')
            ->get();

        $out = [];

        foreach ($ids as $id) {
            /** @var Collection $mine */
            $mine = $results->get($id, collect());
            $code = $codes->first(fn ($c) => $c->students->contains('id', $id));

            $isUni = fn ($r) => $r->evaluator_type === EvaluatorAccessCode::TYPE_UNIVERSITY;

            $uni    = $mine->filter($isUni)->values();
            $school = $mine->reject($isUni)->values();

            $submittedProfileIds = $mine->pluck('evaluator_profile_id')->filter()->all();

            $waiting = $code
                ? $code->profiles
                    ->reject(fn ($p) => in_array($p->id, $submittedProfileIds, true))
                    ->map(fn ($p) => $p->name . ' (' . ($p->evaluator_type === EvaluatorAccessCode::TYPE_UNIVERSITY ? 'University' : 'Cooperating school') . ')')
                    ->values()->all()
                : [];

            $expectedUni    = $code ? (int) $code->max_university_evaluators : 0;
            $expectedSchool = $code ? (int) $code->max_school_evaluators : 0;

            $out[$id] = [
                'has_code'   => $code !== null,
                'code'       => $code,
                'university' => ['done' => $uni->count(), 'expected' => $expectedUni, 'names' => $uni->pluck('evaluator_name')->all()],
                'school'     => ['done' => $school->count(), 'expected' => $expectedSchool, 'names' => $school->pluck('evaluator_name')->all()],
                'done'       => $mine->count(),
                'expected'   => $expectedUni + $expectedSchool,
                'waiting'    => $waiting,
                'complete'   => $code !== null && $uni->count() >= $expectedUni && $school->count() >= $expectedSchool,
            ];
        }

        return $out;
    }
}

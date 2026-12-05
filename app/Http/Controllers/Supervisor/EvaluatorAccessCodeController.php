<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\EvaluatorAccessCode;
use App\Models\ObservationSchedule;
use App\Models\Supervisor;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * One code per program + block. The supervisor picks the students the code may grade
 * and how many evaluators may join with it.
 */
class EvaluatorAccessCodeController extends Controller
{
    private const MAX_ACTIVE     = 20;
    private const MAX_EVALUATORS = 50;

    private function supervisor(Request $request): Supervisor
    {
        $supervisor = Supervisor::where('user_id', $request->user()->id)->first();

        abort_unless($supervisor !== null, 403, 'No supervisor profile found for this account.');

        return $supervisor;
    }

    /** Open Internship deployments of this supervisor (one per student). */
    private function deployments(Supervisor $s): Collection
    {
        return Deployment::with(['student', 'partnerSchool'])
            ->where('supervisor_id', $s->id)
            ->where('program', 'Internship')
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->latest('id')
            ->get()
            ->filter(fn ($d) => $d->student && $d->student->archived_at === null)
            ->unique('student_id')
            ->values();
    }

    /** GET /supervisor/evaluator-codes: pick students, set the evaluator limit, generate. */
    public function blocks(Request $request)
    {
        $supervisor = $this->supervisor($request);
        $deps       = $this->deployments($supervisor);
        $ids        = $deps->pluck('student_id');

        $dates = ObservationSchedule::internship()->notCancelled()
            ->where('supervisor_id', $supervisor->id)
            ->whereIn('student_id', $ids)
            ->get()
            ->keyBy('student_id');

        $locked = Evaluation::where('supervisor_id', $supervisor->id)
            ->whereIn('student_id', $ids)->whereNotNull('confirmed_at')
            ->pluck('student_id')->all();

        $students = $deps->map(fn ($d) => [
            'id'             => $d->student_id,
            'name'           => $d->student->full_name,
            'student_number' => $d->student->student_number,
            'program'        => (string) $d->student->program,
            'block'          => (string) ($d->student->block ?? ''),
            'school_id'      => $d->partner_school_id,
            'school'         => $d->partnerSchool?->school_name ?? 'No school',
            'date'           => $dates->get($d->student_id)?->observation_date?->format('M d, Y'),
            'scheduled'      => $dates->has($d->student_id),
            'locked'         => in_array($d->student_id, $locked, true),
        ])->sortBy('name')->values();

        $codes = EvaluatorAccessCode::with(['students', 'results', 'profiles'])
            ->where('supervisor_id', $supervisor->id)
            ->latest()->limit(40)->get();

        return view('supervisor.evaluator-codes.index', [
            'students'   => $students,
            'codes'      => $codes,
            'newCode'    => session('new_code'),
            'ttlMinutes' => (int) config('grading.evaluator_code_ttl_minutes', 180),
        ]);
    }

    /** POST /supervisor/evaluator-codes */
    public function store(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $data = $request->validate([
            'student_ids'    => ['required', 'array', 'min:1'],
            'student_ids.*'  => ['integer'],
            'max_evaluators' => ['required', 'integer', 'min:1', 'max:' . self::MAX_EVALUATORS],
        ], ['student_ids.required' => 'Pick at least one student for this code.']);

        $wanted = collect($data['student_ids'])->unique()->values();
        $deps   = $this->deployments($supervisor)->whereIn('student_id', $wanted->all())->values();

        if ($deps->count() !== $wanted->count()) {
            return back()->withInput()->with('error', 'You can only pick your own Internship students.');
        }

        return $this->make($supervisor, $deps, (int) $data['max_evaluators']);
    }

    /** POST /supervisor/evaluations/{evaluation}/evaluator-codes: a code for this one student. */
    public function storeForEvaluation(Request $request, Evaluation $evaluation)
    {
        $supervisor = $this->supervisor($request);
        abort_unless($evaluation->supervisor_id === $supervisor->id, 403);

        if ($evaluation->isLocked()) {
            return back()->with('error', 'This evaluation is confirmed. No more codes can be generated.');
        }

        $data = $request->validate([
            'max_evaluators' => ['required', 'integer', 'min:1', 'max:' . self::MAX_EVALUATORS],
        ]);

        $deps = $this->deployments($supervisor)->where('student_id', $evaluation->student_id)->values();

        if ($deps->isEmpty()) {
            return back()->with('error', 'This student has no open Internship deployment with you.');
        }

        return $this->make($supervisor, $deps, (int) $data['max_evaluators']);
    }

    private function make(Supervisor $supervisor, Collection $deps, int $maxEvaluators)
    {
        $students = $deps->pluck('student');

        if ($students->pluck('program')->unique()->count() > 1 || $students->pluck('block')->map(fn ($b) => (string) $b)->unique()->count() > 1) {
            return back()->withInput()->with('error', 'One code covers one program and one block. Pick students from the same block.');
        }

        $ids = $students->pluck('id');

        if (Evaluation::whereIn('student_id', $ids)->whereNotNull('confirmed_at')->exists()) {
            return back()->withInput()->with('error', 'A picked student is already confirmed. Ask the coordinator to reopen it first.');
        }

        $obs = ObservationSchedule::internship()->notCancelled()
            ->where('supervisor_id', $supervisor->id)->whereIn('student_id', $ids)->get();

        if ($obs->pluck('student_id')->unique()->count() < $ids->count()) {
            return back()->withInput()->with('error', 'Schedule the final observation for every picked student first. The code opens on that date.');
        }

        if (EvaluatorAccessCode::where('supervisor_id', $supervisor->id)->usable()->count() >= self::MAX_ACTIVE) {
            return back()->with('error', 'Too many active codes. Revoke an unused one first.');
        }

        $ttl     = now()->addMinutes((int) config('grading.evaluator_code_ttl_minutes', 180));
        $demoEnd = Carbon::parse($obs->max('observation_date')->toDateString() . ' 23:59:59', 'Asia/Manila')->addDay();
        $expires = $demoEnd->gt($ttl) ? $demoEnd : $ttl;

        $schools  = $deps->pluck('partner_school_id')->unique();
        $schoolId = $schools->count() === 1 ? (int) $schools->first() : null;

        [$model, $plain] = EvaluatorAccessCode::generateFor($supervisor, $students, $expires, $schoolId, $maxEvaluators);

        return back()
            ->with('new_code', [
                'code'           => $plain,
                'max_evaluators' => $model->max_evaluators,
                'students'       => $students->count(),
                'expires_at'     => $model->expires_at->format('M d, Y h:i A'),
            ])
            ->with('success', 'Code generated. Copy it now. It will not be shown again.');
    }

    /** GET /supervisor/evaluations/{evaluation}/evaluator-codes: codes and results of one student. */
    public function index(Request $request, Evaluation $evaluation)
    {
        $supervisor = $this->supervisor($request);
        abort_unless($evaluation->supervisor_id === $supervisor->id, 403, 'You are not authorized to manage codes for this evaluation.');

        $codes = EvaluatorAccessCode::with(['students', 'profiles'])
            ->whereHas('students', fn ($q) => $q->where('students.id', $evaluation->student_id))
            ->latest()->get();

        return view('supervisor.evaluations.evaluator-codes.index', [
            'evaluation' => $evaluation->load('student'),
            'codes'      => $codes,
            'results'    => $evaluation->otherEvaluatorResults()->latest()->get(),
            'isLocked'   => $evaluation->isLocked(),
            'newCode'    => session('new_code'),
            'ttlMinutes' => (int) config('grading.evaluator_code_ttl_minutes', 180),
        ]);
    }

    /**
     * PATCH /supervisor/evaluator-codes/{evaluatorAccessCode}/capacity
     * Either university_evaluators + school_evaluators (session codes), or max_evaluators (older codes).
     */
    public function capacity(Request $request, EvaluatorAccessCode $evaluatorAccessCode)
    {
        $supervisor = $this->supervisor($request);
        abort_unless($evaluatorAccessCode->supervisor_id === $supervisor->id, 403);

        if ($request->has('university_evaluators') || $request->has('school_evaluators')) {
            $uniUsed    = $evaluatorAccessCode->joinedCount(EvaluatorAccessCode::TYPE_UNIVERSITY);
            $schoolUsed = $evaluatorAccessCode->joinedCount(EvaluatorAccessCode::TYPE_SCHOOL);

            $data = $request->validate([
                'university_evaluators' => ['required', 'integer', 'min:' . $uniUsed, 'max:' . self::MAX_EVALUATORS],
                'school_evaluators'     => ['required', 'integer', 'min:' . $schoolUsed, 'max:' . self::MAX_EVALUATORS],
            ], [
                'university_evaluators.min' => "{$uniUsed} University evaluators already joined. The limit cannot go below that.",
                'school_evaluators.min'     => "{$schoolUsed} Cooperating school evaluators already joined. The limit cannot go below that.",
            ]);

            if ((int) $data['university_evaluators'] + (int) $data['school_evaluators'] < 1) {
                return back()->with('error', 'Allow at least one evaluator.');
            }

            $evaluatorAccessCode->setLimits((int) $data['university_evaluators'], (int) $data['school_evaluators']);

            return back()->with('success', 'Evaluator limits updated.');
        }

        $used = $evaluatorAccessCode->profiles()->count();

        $data = $request->validate(
            ['max_evaluators' => ['required', 'integer', 'min:' . max(1, $used), 'max:' . self::MAX_EVALUATORS]],
            ['max_evaluators.min' => "{$used} evaluators already joined. The limit cannot go below that."]
        );

        // Older codes: one shared limit (each kind may use all of it).
        $evaluatorAccessCode->forceFill([
            'max_evaluators'            => $data['max_evaluators'],
            'max_university_evaluators' => $data['max_evaluators'],
            'max_school_evaluators'     => $data['max_evaluators'],
        ])->save();

        return back()->with('success', 'Evaluator limit updated.');
    }

    /** PATCH /supervisor/evaluator-codes/{evaluatorAccessCode}/revoke */
    public function revoke(Request $request, EvaluatorAccessCode $evaluatorAccessCode)
    {
        $supervisor = $this->supervisor($request);
        abort_unless($evaluatorAccessCode->supervisor_id === $supervisor->id, 403);

        if ($evaluatorAccessCode->isRevoked()) {
            return back()->with('info', 'This code is already revoked.');
        }

        $evaluatorAccessCode->update(['revoked_at' => now()]);

        return back()->with('success', 'Code revoked.');
    }
}
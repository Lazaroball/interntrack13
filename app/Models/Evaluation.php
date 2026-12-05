<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Evaluation extends Model
{
    use HasFactory;

    const RESULT_PASSED = 'passed';
    const RESULT_FAILED = 'failed';

    protected $fillable = [
        'observation_schedule_id', 'student_id', 'supervisor_id', 'deployment_id',
        'block', 'cooperating_school', 'major', 'evaluation_date', 'comments',
        'evaluation_form_version_id',

        // The old criterion_1_score … criterion_27_score columns are no longer written.
        // Scores live in evaluation_scores (one row per question).

        'supervisor_total_score', 'other_evaluators_count', 'other_evaluators_average',
        'demo_average', 'activities_grade', 'final_grade', 'passing_grade', 'result',
        'confirmed_at', 'confirmed_by',
        'coordinator_confirmed_at', 'coordinator_confirmed_by', 'reopened_at', 'reopen_reason',

        'rating', 'overall_score',
    ];

    protected $casts = [
        'evaluation_date'          => 'date',
        'confirmed_at'             => 'datetime',
        'coordinator_confirmed_at' => 'datetime',
        'reopened_at'              => 'datetime',

        'rating'                   => 'decimal:2',
        'overall_score'            => 'decimal:2',
        'supervisor_total_score'   => 'decimal:2',
        'other_evaluators_average' => 'decimal:2',
        'demo_average'             => 'decimal:2',
        'activities_grade'         => 'decimal:2',
        'final_grade'              => 'decimal:2',
        'passing_grade'            => 'decimal:2',
        'other_evaluators_count'   => 'integer',
    ];

    /* ------------------------------ Relationships ------------------------------ */

    public function student()             { return $this->belongsTo(Student::class); }
    public function supervisor()          { return $this->belongsTo(Supervisor::class); }
    public function deployment()          { return $this->belongsTo(Deployment::class); }
    public function observationSchedule() { return $this->belongsTo(ObservationSchedule::class, 'observation_schedule_id'); }
    public function confirmedBy()         { return $this->belongsTo(User::class, 'confirmed_by'); }
    public function coordinatorConfirmedBy() { return $this->belongsTo(Coordinator::class, 'coordinator_confirmed_by'); }

    /** The form version this evaluation is graded with. */
    public function formVersion()
    {
        return $this->belongsTo(EvaluationFormVersion::class, 'evaluation_form_version_id');
    }

    /** One row per answered question. */
    public function scores()
    {
        return $this->hasMany(EvaluationScore::class);
    }

    /** Every evaluator grade for this student's Internship deployment. */
    public function otherEvaluatorResults()
    {
        return $this->hasMany(OtherEvaluatorResult::class, 'deployment_id', 'deployment_id');
    }

    /* ---------------------------------- States --------------------------------- */

    /** The supervisor confirmed: locked, demo grade computed, sent to the coordinator. */
    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    /** Locked for the supervisor and the evaluators. */
    public function isLocked(): bool
    {
        return $this->isConfirmed();
    }

    /** The coordinator confirmed the final evaluation. */
    public function isFinal(): bool
    {
        return $this->coordinator_confirmed_at !== null;
    }

    /** Every question of the form has a score. */
    public function isComplete(): bool
    {
        $form = $this->form();

        if (! $form) {
            return false;
        }

        $scores = $this->scoreMap();

        return $form->allCriteria()->every(fn ($c) => array_key_exists($c->id, $scores));
    }

    /** Number of questions on this evaluation's form. */
    public function criteriaCount(): int
    {
        return $this->form()?->allCriteria()->count() ?? 0;
    }

    /* ------------------------------ Evaluation areas ---------------------------- */

    /** The form version (areas and questions loaded). */
    public function form(): ?EvaluationFormVersion
    {
        $form = $this->relationLoaded('formVersion')
            ? $this->formVersion
            : $this->formVersion()->first();

        if ($form) {
            $form->loadedAreas();
            $this->setRelation('formVersion', $form);
        }

        return $form;
    }

    /** [criterion_id => score] */
    public function scoreMap(): array
    {
        $scores = $this->relationLoaded('scores') ? $this->scores : $this->scores()->get();
        $this->setRelation('scores', $scores);

        return $scores->mapWithKeys(fn ($s) => [$s->evaluation_form_criterion_id => (float) $s->score])->all();
    }

    /**
     * Per-area result, in form order:
     *  [['area' => EvaluationFormArea, 'score' => float, 'points' => float], ...]
     */
    public function areaScores(): array
    {
        $form = $this->form();

        if (! $form) {
            return [];
        }

        $scores = $this->scoreMap();

        return $form->loadedAreas()->map(fn ($area) => [
            'area'   => $area,
            'score'  => round($area->criteria->sum(fn ($c) => $scores[$c->id] ?? 0), 2),
            'points' => $area->points(),
        ])->values()->all();
    }

    /** Raw points earned (before scaling to 100). */
    public function rawSupervisorPoints(): float
    {
        return round(collect($this->areaScores())->sum('score'), 2);
    }

    /** Supervisor total out of 100. Scaled when the form's points do not add up to 100. */
    public function calculateSupervisorTotal(): float
    {
        $form = $this->form();

        return $form ? $form->scaleTo100($this->rawSupervisorPoints()) : 0.0;
    }

    /* ------------------------------ Grade computation --------------------------- */

    protected function activitySummary(): ?array
    {
        if (! class_exists(Activity::class)) {
            return null;
        }

        try {
            $student = $this->student ?: $this->student()->first();

            return $student ? Activity::summaryFor($student, 'Internship') : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Demo grade = average of (supervisor total + every evaluator grade).
     * Final grade = 60% demo grade + 40% activities grade (config/grading.php).
     *
     * Activities are counted once the coordinator has graded them, but they never
     * block anything: while no activity is graded the final is the demo grade only
     * ('provisional' => true) and it updates by itself when activities are graded.
     */
    public function computeBreakdown(): array
    {
        $supervisorTotal = $this->calculateSupervisorTotal();

        $others = $this->otherEvaluatorResults
            ->pluck('final_grade')->map(fn ($g) => (float) $g)->values();

        $demo     = round((float) $others->concat([$supervisorTotal])->avg(), 2);
        $actGrade = $this->activitySummary()['grade'] ?? null;

        $w       = $this->gradingWeights();
        $final   = $actGrade !== null
            ? round($demo * $w['evaluators'] + $actGrade * $w['activities'], 2)
            : $demo;
        $passing = (float) config('grading.passing_grade', 75);

        return [
            'supervisor_total' => $supervisorTotal,
            'others_count'     => $others->count(),
            'others_average'   => $others->isNotEmpty() ? round((float) $others->avg(), 2) : null,
            'demo_average'     => $demo,
            'activities_grade' => $actGrade,
            'weights'          => $w,
            'provisional'      => $actGrade === null,
            'final_grade'      => $final,
            'passing_grade'    => $passing,
            'result'           => $final >= $passing ? self::RESULT_PASSED : self::RESULT_FAILED,
            'is_final'         => $this->isConfirmed(),
        ];
    }

    /** Internship percentages of this student's batch (school year of the deployment). */
    public function gradingWeights(): array
    {
        $schoolYear = $this->deployment?->school_year
            ?: ($this->student ? Activity::schoolYearFor($this->student, 'Internship') : null);

        return GradingWeight::weightsFor($schoolYear)['internship'];
    }

    /** Stored values once the supervisor confirmed, live preview before. */
    public function breakdown(): array
    {
        if (! $this->isConfirmed()) {
            return $this->computeBreakdown();
        }

        return [
            'supervisor_total' => (float) $this->supervisor_total_score,
            'others_count'     => (int) $this->other_evaluators_count,
            'others_average'   => $this->other_evaluators_average !== null ? (float) $this->other_evaluators_average : null,
            'demo_average'     => $this->demo_average !== null ? (float) $this->demo_average : (float) $this->final_grade,
            'activities_grade' => $this->activities_grade !== null ? (float) $this->activities_grade : null,
            'weights'          => $this->gradingWeights(),
            'provisional'      => $this->activities_grade === null,
            'final_grade'      => (float) $this->final_grade,
            'passing_grade'    => (float) $this->passing_grade,
            'result'           => $this->result,
            'is_final'         => true,
        ];
    }

    /** Recomputes and stores the grades from the current scores, results and activities. */
    public function recalculate(): array
    {
        $this->unsetRelation('otherEvaluatorResults');
        $this->unsetRelation('scores');
        $this->load(['student', 'deployment.partnerSchool']);

        $b = $this->computeBreakdown();

        $this->forceFill([
            'supervisor_total_score'   => $b['supervisor_total'],
            'other_evaluators_count'   => $b['others_count'],
            'other_evaluators_average' => $b['others_average'],
            'demo_average'             => $b['demo_average'],
            'activities_grade'         => $b['activities_grade'],
            'final_grade'              => $b['final_grade'],
            'passing_grade'            => $b['passing_grade'],
            'result'                   => $b['result'],
            'cooperating_school'       => $this->deployment?->partnerSchool?->school_name ?? $this->cooperating_school,
            'major'                    => $this->student?->program ?? $this->major,
            'block'                    => $this->student?->block ?? $this->block,
        ])->save();

        return $b;
    }

    /** Supervisor confirms: locks the evaluation and sends it to the coordinator. Call inside a transaction. */
    public function confirm(int $userId): void
    {
        $this->recalculate();

        $this->forceFill([
            'confirmed_at'  => now(),
            'confirmed_by'  => $userId,
            'reopened_at'   => null,
            'reopen_reason' => null,
        ])->save();
    }

    /**
     * Why the coordinator cannot confirm the final evaluation yet. Null = ready.
     * Only the supervisor's confirmation is needed. Activities (Field Study or
     * Internship) never block this button.
     */
    public function finalBlocker(): ?string
    {
        if (! $this->isConfirmed()) {
            return 'The supervisor has not confirmed the evaluation yet.';
        }

        return null;
    }

    /** Coordinator confirms the final evaluation and the final grade. */
    public function coordinatorConfirm(int $coordinatorId): void
    {
        $this->recalculate();

        $this->forceFill([
            'coordinator_confirmed_at' => now(),
            'coordinator_confirmed_by' => $coordinatorId,
        ])->save();
    }

    /** Coordinator reopens: the supervisor and the evaluator codes can change things again. */
    public function reopen(string $reason): void
    {
        DB::transaction(function () use ($reason) {
            $this->forceFill([
                'confirmed_at'             => null,
                'confirmed_by'             => null,
                'coordinator_confirmed_at' => null,
                'coordinator_confirmed_by' => null,
                'final_grade'              => null,
                'result'                   => null,
                'reopened_at'              => now(),
                'reopen_reason'            => $reason,
            ])->save();

            $until = now()->addDays(2);

            EvaluatorAccessCode::whereNull('revoked_at')
                ->where('expires_at', '<', $until)
                ->whereHas('students', fn ($q) => $q->where('students.id', $this->student_id))
                ->update(['expires_at' => $until]);
        });
    }

    /**
     * Called whenever activity points change. Keeps the stored grades in step
     * with the activities for any confirmed evaluation, until the student has
     * passed the Internship. Never confirms anything.
     */
    public function tryFinalize(?int $userId = null): ?string
    {
        if ($this->isConfirmed()
            && Student::whereKey($this->student_id)->value('internship_completed_at') === null) {
            $this->recalculate();
        }

        return null;
    }

    public function getResultLabelAttribute(): ?string
    {
        return match ($this->result) {
            self::RESULT_PASSED => 'Passed',
            self::RESULT_FAILED => 'Failed',
            default             => null,
        };
    }
}
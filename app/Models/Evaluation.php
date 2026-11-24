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

        'criterion_1_score', 'criterion_2_score', 'criterion_3_score', 'criterion_4_score', 'criterion_5_score',
        'criterion_6_score', 'criterion_7_score', 'criterion_8_score', 'criterion_9_score',
        'criterion_10_score', 'criterion_11_score', 'criterion_12_score', 'criterion_13_score', 'criterion_14_score',
        'criterion_15_score', 'criterion_16_score', 'criterion_17_score', 'criterion_18_score', 'criterion_19_score',
        'criterion_20_score', 'criterion_21_score', 'criterion_22_score', 'criterion_23_score', 'criterion_24_score',
        'criterion_25_score', 'criterion_26_score', 'criterion_27_score',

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

        'criterion_1_score' => 'decimal:2', 'criterion_2_score' => 'decimal:2',
        'criterion_3_score' => 'decimal:2', 'criterion_4_score' => 'decimal:2',
        'criterion_5_score' => 'decimal:2', 'criterion_6_score' => 'decimal:2',
        'criterion_7_score' => 'decimal:2', 'criterion_8_score' => 'decimal:2',
        'criterion_9_score' => 'decimal:2', 'criterion_10_score' => 'decimal:2',
        'criterion_11_score' => 'decimal:2', 'criterion_12_score' => 'decimal:2',
        'criterion_13_score' => 'decimal:2', 'criterion_14_score' => 'decimal:2',
        'criterion_15_score' => 'decimal:2', 'criterion_16_score' => 'decimal:2',
        'criterion_17_score' => 'decimal:2', 'criterion_18_score' => 'decimal:2',
        'criterion_19_score' => 'decimal:2', 'criterion_20_score' => 'decimal:2',
        'criterion_21_score' => 'decimal:2', 'criterion_22_score' => 'decimal:2',
        'criterion_23_score' => 'decimal:2', 'criterion_24_score' => 'decimal:2',
        'criterion_25_score' => 'decimal:2', 'criterion_26_score' => 'decimal:2',
        'criterion_27_score' => 'decimal:2',
    ];

    /* ------------------------------ Relationships ------------------------------ */

    public function student()             { return $this->belongsTo(Student::class); }
    public function supervisor()          { return $this->belongsTo(Supervisor::class); }
    public function deployment()          { return $this->belongsTo(Deployment::class); }
    public function observationSchedule() { return $this->belongsTo(ObservationSchedule::class, 'observation_schedule_id'); }
    public function confirmedBy()         { return $this->belongsTo(User::class, 'confirmed_by'); }
    public function coordinatorConfirmedBy() { return $this->belongsTo(Coordinator::class, 'coordinator_confirmed_by'); }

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

    public function isComplete(): bool
    {
        for ($i = 1; $i <= 27; $i++) {
            if ($this->{"criterion_{$i}_score"} === null) {
                return false;
            }
        }

        return true;
    }

    /* ------------------------------ Evaluation areas ---------------------------- */

    public function getAreaOneScoreAttribute(): float   { return $this->sumCriteria(1, 5); }
    public function getAreaTwoScoreAttribute(): float   { return $this->sumCriteria(6, 9); }
    public function getAreaThreeScoreAttribute(): float { return $this->sumCriteria(10, 19); }
    public function getAreaFourScoreAttribute(): float  { return $this->sumCriteria(20, 24); }
    public function getAreaFiveScoreAttribute(): float  { return $this->sumCriteria(25, 27); }

    protected function sumCriteria(int $start, int $end): float
    {
        $total = 0;

        for ($i = $start; $i <= $end; $i++) {
            $total += (float) ($this->{"criterion_{$i}_score"} ?? 0);
        }

        return $total;
    }

    public function sumCriteriaPublic(int $start, int $end): float
    {
        return $this->sumCriteria($start, $end);
    }

    public function calculateSupervisorTotal(): float
    {
        return round(
            $this->area_one_score + $this->area_two_score + $this->area_three_score
            + $this->area_four_score + $this->area_five_score,
            2
        );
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

        $w       = config('grading.weights.internship', ['evaluators' => 0.6, 'activities' => 0.4]);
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
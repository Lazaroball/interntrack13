<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'student_number',
        'email',
        'mobile_number',
        'reference_number',
        'first_name',
        'middle_name',
        'last_name',
        'gender',
        'program',
        'program_type',
        'year_level',
        'course_code',
        'block',
        'field_study_hours',
        'internship_hours',
        'is_eligible',
        'field_study_status',
        'preferred_partner_school_id',
        'status',
        'is_imported',
        'is_late_enrollee',
        'registration_status',
        'enrollment_form_path',
        'field_study_1_completed_at',
        'field_study_completed_at',

        // Internship stage
        'internship_status',
        'internship_coordinator_passed_at',
        'internship_coordinator_passed_by',
        'internship_supervisor_passed_at',
        'internship_supervisor_passed_by',
        'internship_completed_at',
        // for Admin record delete
        'archived_at', 'archived_by', 'archive_reason', 'archive_remarks',
        'archive_batch', 'user_status_before_archive',
    ];

    protected $casts = [
        'year_level'                       => 'integer',
        'field_study_hours'                => 'decimal:4',
        'internship_hours'                 => 'decimal:4',
        'is_eligible'                      => 'boolean',
        'is_imported'                      => 'boolean',
        'is_late_enrollee'                 => 'boolean',
        'field_study_1_completed_at'       => 'datetime',
        'field_study_completed_at'         => 'datetime',

        // Internship stage
        'internship_coordinator_passed_at' => 'datetime',
        'internship_supervisor_passed_at'  => 'datetime',
        'internship_completed_at'          => 'datetime',

        // for admin record delete
        'archived_at'                => 'datetime',
        'user_status_before_archive' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | Model events
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        // A student on the Internship track is never left 'locked'.
        // (Mass updates through the query builder skip this hook.)
        static::saving(function (Student $student) {
            if ($student->is_internship_track
                && ($student->internship_status ?? 'locked') === 'locked') {
                $student->internship_status = 'pending_review';
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function preferredPartnerSchool()
    {
        return $this->belongsTo(
            PartnerSchool::class,
            'preferred_partner_school_id'
        );
    }

    public function deployments()
    {
        return $this->hasMany(Deployment::class);
    }

    public function deployment()
    {
        return $this->hasOne(Deployment::class)->latestOfMany();
    }

    public function currentDeployment()
    {
        return $this->hasOne(Deployment::class)
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->latestOfMany('id');
    }

    public function internshipDeployment()
    {
        return $this->hasOne(Deployment::class)
            ->where('program', 'Internship')
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->latestOfMany('id');
    }

    public function fieldStudyDeployment()
    {
        return $this->hasOne(Deployment::class)
            ->where('program', 'Field Study')
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->latestOfMany('id');
    }

    /** All supervisor evaluations (Internship final observation). */
    public function evaluations()
    {
        return $this->hasMany(Evaluation::class);
    }

    /** Coordinator-entered FS1 / FS2 grades (university half). */
    public function fieldStudyGrades()
    {
        return $this->hasMany(FieldStudyGrade::class);
    }

    /** The school grading form (Total Points + photo of the signed paper form). */
    public function fieldStudySchoolGrade()
    {
        return $this->hasOne(FieldStudySchoolGrade::class);
    }

    /** Grade record for one Field Study level (1 or 2), or null. */
    public function fieldStudyGrade(int $level): ?FieldStudyGrade
    {
        return $this->relationLoaded('fieldStudyGrades')
            ? $this->fieldStudyGrades->firstWhere('level', $level)
            : $this->fieldStudyGrades()->where('level', $level)->first();
    }

    public function headAssignments()
    {
        return $this->hasMany(StudentHeadAssignment::class);
    }

    /** The student's current assignment as Student Head, if any. */
    public function activeHeadAssignment()
    {
        return $this->hasOne(StudentHeadAssignment::class)->where('status', StudentHeadAssignment::ACTIVE);
    }

    // for admin delete record
    public function archivedBy()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getFullNameAttribute(): string
    {
        return trim(
            $this->first_name . ' ' .
            ($this->middle_name ? $this->middle_name . ' ' : '') .
            $this->last_name
        );
    }

    public function getFieldStudyStatusLabelAttribute(): string
    {
        return match ($this->field_study_status) {
            'pending_review'          => 'Pending Review',
            'requirements_incomplete' => 'Requirements Incomplete',
            'requirements_approved'   => 'Requirements Approved',
            'accepted'                => 'Accepted for Field Study',
            'rejected'                => 'Rejected / Needs Correction',
            default                   => 'Pending Review',
        };
    }

    public function getIsDeployedAttribute(): bool
    {
        return $this->deployments()
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->exists();
    }

    public function getIsStudentHeadAttribute(): bool
    {
        return $this->activeHeadAssignment()->exists();
    }

    public function getIsArchivedAttribute(): bool
    {
        return $this->archived_at !== null;
    }
        /** 1.9833 -> "1h 59m" */
    public static function hm($hours): string
    {
        $m = (int) round(((float) $hours) * 60);

        return intdiv($m, 60) . 'h ' . ($m % 60) . 'm';
    }

    /** True only when the FULL required hours are done (59 min of 1 hr = false). */
    public static function reached($hours, $required): bool
    {
        return (int) round(((float) $hours) * 60) >= ((int) $required) * 60;
    }

    /** Whole percent, rounded DOWN so it never shows 100% before the requirement is met. */
    public static function percent($hours, $required): int
    {
        $required = (int) $required;

        if ($required <= 0) {
            return 0;
        }

        $minutes = (int) round(((float) $hours) * 60);

        return (int) min(100, floor($minutes * 100 / ($required * 60)));
    }
    /** Partner school of the student's approved, open deployment (null if none). */
public function getCurrentSchoolIdAttribute(): ?int
{
    $id = $this->deployments()
        ->deployed()
        ->whereNull('completed_at')
        ->orderByDesc('id')
        ->value('partner_school_id');

    return $id ? (int) $id : null;
}

    /*
    |--------------------------------------------------------------------------
    | Field Study levels (FS1 / FS2)
    |--------------------------------------------------------------------------
    */

    /**
     * Which Field Study level the student is on right now.
     * 1 = Field Study 1, 2 = Field Study 2, null = Field Study is finished.
     */
    public function getCurrentFieldStudyLevelAttribute(): ?int
    {
        if ($this->field_study_completed_at !== null) {
            return null;
        }

        return $this->field_study_1_completed_at !== null ? 2 : 1;
    }

    /**
     * The ONE module the student works in. Internship when the student is on
     * the Internship track, otherwise Field Study. The two never show together.
     */
    public function getActiveStageAttribute(): string
    {
        return $this->is_internship_unlocked ? 'Internship' : 'Field Study';
    }

    /*
    |--------------------------------------------------------------------------
    | Activity stage (ONE shared rule for the Activities pages)
    |--------------------------------------------------------------------------
    */

    /**
     * Students who work in this Activity stage right now.
     *
     *  Internship  = on the Internship track.
     *  Field Study = NOT on the Internship track.
     *     FS1 = has not cleared FS1 yet (everyone, when $includeFinished).
     *     FS2 = has cleared FS1.
     */
   public function scopeOnActivityStage($q, string $stage, ?int $level = null, bool $includeFinished = false)
{
    $track = "LOWER(TRIM(COALESCE(program_type, ''))) = 'internship'";

    if ($stage === 'Internship') {
        return $q->whereRaw($track);
    }

    // Field Study: FS1 and FS2 run side by side. FS2 never waits for FS1.
    return $q->whereRaw("NOT ({$track})");
}
    /*
    |--------------------------------------------------------------------------
    | Block and course code (blocks and codes are set by the admin)
    |--------------------------------------------------------------------------
    */

    /** The stage this student is in now: field_study_1, field_study_2 or internship. */
    public function currentStageKey(): string
    {
        if ($this->is_internship_track) {
            return StagePeriod::INTERNSHIP;
        }

        return $this->field_study_1_completed_at !== null ? StagePeriod::FIELD_STUDY_2 : StagePeriod::FIELD_STUDY_1;
    }

    /** Public URL of the student's profile picture (set by the student), or null. */
    public function getPhotoUrlAttribute(): ?string
    {
        $path = $this->user?->profile_photo;

        return $path ? asset('storage/' . ltrim($path, '/')) : null;
    }

    /** Filter by what the student already finished: field_study, internship or none (neither yet). */
    public function scopeCompletion($query, ?string $value)
    {
        return match ($value) {
            'field_study' => $query->whereNotNull('students.field_study_completed_at'),
            'internship'  => $query->whereNotNull('students.internship_completed_at'),
            'none'        => $query->whereNull('students.field_study_completed_at')->whereNull('students.internship_completed_at'),
            default       => $query,
        };
    }

    /** The course code (for example C211) of this student's program + block + current stage, or null. */
    public function getBlockCourseCodeAttribute(): ?string
    {
        return ProgramBlock::courseCodeFor($this->program, $this->block, $this->currentStageKey());
    }

    /** Accepted in the current stage: from now on only the admin can change the block. */
    public function getBlockLockedAttribute(): bool
    {
        return $this->is_internship_track
            ? $this->internship_status === 'accepted'
            : $this->field_study_status === 'accepted';
    }

    public function blockChanges()
    {
        return $this->hasMany(StudentBlockChange::class)->latest('id');
    }

    /**
     * Has this student ever worked in Field Study?
     * A student re-enrolled for Internship (program_type = Internship) keeps
     * access to their old Field Study activities and grades.
     */
    public function getHasFieldStudyHistoryAttribute(): bool
    {
        return $this->field_study_1_completed_at !== null
            || $this->field_study_completed_at !== null
            || $this->field_study_status === 'accepted'
            || $this->fieldStudyGrades()->exists()
            || $this->deployments()
                ->where('program', 'Field Study')
                ->where('status', '!=', 'cancelled')
                ->exists();
    }

    /** Query version of has_field_study_history. */
    public function scopeWithFieldStudyHistory($q)
    {
        return $q->where(function ($w) {
            $w->whereNotNull('field_study_1_completed_at')
                ->orWhereNotNull('field_study_completed_at')
                ->orWhere('field_study_status', 'accepted')
                ->orWhereHas('fieldStudyGrades')
                ->orWhereHas('deployments', fn ($d) => $d
                    ->where('program', 'Field Study')
                    ->where('status', '!=', 'cancelled'));
        });
    }

    /** Can this student's Activities be opened or graded in this stage / level? */
   public function isOnActivityStage(string $stage, ?int $level = null): bool
{
    // Internship depends only on the Internship track.
    if ($stage === 'Internship') {
        return $this->is_internship_track;
    }

    // Field Study: any Field Study student. Internship-track students
    // only if they actually did Field Study before.
       return ! $this->is_internship_track;
}

    /**
     * Are the activity grades of this stage frozen?
     *  Field Study: the level is completed.
     *  Internship : the Internship is passed, or the coordinator confirmed the
     *               final evaluation of the current deployment (reopen it to change grades).
     */
    public function activitiesLocked(string $stage, ?int $level = null): bool
    {
        if ($stage !== 'Internship') {
            return $this->fieldStudyLevelLocked($level ?? 1);
        }

               // Frozen once the Internship is completed or the pass request was sent to the
        // supervisor. Confirming the final evaluation does not freeze the activities,
        // because the coordinator's activity grade is needed to pass the student.
        return $this->internship_completed_at !== null
            || $this->internship_coordinator_passed_at !== null;
    }

    /** Internship grade for the Student Grades page: evaluators 60% + activities 40%. */
    public function internshipGradeBreakdown(): ?array
    {
        $hasInternship = $this->is_internship_track
            || $this->deployments()->where('program', 'Internship')->where('status', '!=', 'cancelled')->exists();

        if (! $hasInternship) {
            return null;
        }

        $activities = Activity::summaryFor($this, 'Internship');

        $evaluation = Evaluation::where('student_id', $this->id)
            ->orderByRaw('confirmed_at IS NULL')   // confirmed first
            ->orderByDesc('id')
            ->first();

        if (! $evaluation) {
            return [
                'evaluation'       => null,
                'activities'       => $activities,
                'activities_grade' => $activities['grade'],
                'final_grade'      => null,
                'result'           => null,
                'is_final'         => false,
            ];
        }

        return $evaluation->breakdown() + ['evaluation' => $evaluation, 'activities' => $activities];
    }

    /** Everything the Student Grades page needs, from the one source. */
    public function gradeOverview(): array
    {
        return [
            'field_study_1' => $this->fieldStudyBreakdown(1),
            'field_study_2' => $this->fieldStudyBreakdown(2),
            'internship'    => $this->internshipGradeBreakdown(),
        ];
    }
    /** Grades link shows only after the coordinator released something. */
    public function getCanSeeGradesAttribute(): bool
    {
        if ($this->is_internship_track) {
            return $this->releasedInternshipEvaluation() !== null;
        }

        return $this->field_study_1_completed_at !== null;
    }

    /** Supervisor AND coordinator confirmed. Reopening clears both, so it disappears again. */
    public function releasedInternshipEvaluation(): ?Evaluation
    {
        return Evaluation::where('student_id', $this->id)
            ->whereNotNull('confirmed_at')
            ->whereNotNull('coordinator_confirmed_at')
            ->latest('coordinator_confirmed_at')
            ->first();
    }

    /** What the student sees on Grades and Evaluation. Null = nothing released. */
    public function gradesForStudent(): ?array
    {
        if (! $this->can_see_grades) {
            return null;
        }

        if ($this->is_internship_track) {
            $e = $this->releasedInternshipEvaluation()->load('otherEvaluatorResults');
            $b = $e->breakdown();

            $w       = $b['weights'] ?? GradingWeight::forStudent($this, 'internship');
            $demo    = (float) $b['demo_average'];
            $act     = $b['activities_grade'] ?? Activity::summaryFor($this, 'Internship')['grade'];
            $final   = $act !== null ? round($demo * $w['evaluators'] + $act * $w['activities'], 2) : null;
            $passing = (float) $b['passing_grade'];

            return [
                'stage'      => 'Internship',
                'internship' => [
                    'supervisor_total'    => $b['supervisor_total'],
                    'others_count'        => $b['others_count'],
                    'others_average'      => $b['others_average'],
                    'evaluation_grade'    => $demo,
                    'activities_grade'    => $act,
                    'weights'             => $w,
                    'final_grade'         => $final,
                    'passing_grade'       => $passing,
                    'result'              => $final === null ? null : ($final >= $passing ? 'passed' : 'failed'),
                    'supervisor_comments' => $e->comments,
                    'evaluator_remarks'   => $e->otherEvaluatorResults->pluck('remarks')->filter()->values()->all(),
                ],
            ];
        }

        $form = $this->fieldStudySchoolGrade;
        $fs2  = $form && $form->confirmed_at !== null ? $this->fieldStudyBreakdown(2) : null;

        if ($fs2) {
            $fs2['suggestion'] = $form->remarks;
        }

        return [
            'stage'  => 'Field Study',
            'levels' => [1 => $this->fieldStudyBreakdown(1), 2 => $fs2],
        ];
    }
    /**
     * A level's grade is locked once that level is completed.
     * Completing FS2 locks both levels.
     */
    public function fieldStudyLevelLocked(int $level): bool
    {
        if ($this->field_study_completed_at !== null) {
            return true;
        }

        return $level === 1 && $this->field_study_1_completed_at !== null;
    }

    /**
     * Grade breakdown for one Field Study level, or null when no activity is checked yet.
     *
     *  FS1: final = activities grade (100% coordinator)
     *  FS2: final = 50% activities + 50% school form (Cooperating Teacher), once the form is confirmed
     *
     * 'university' is kept as an alias of 'activities' so older views keep working.
     */
    public function fieldStudyBreakdown(int $level): ?array
    {
        $summary    = Activity::summaryFor($this, 'Field Study', $level);
        $activities = $summary['grade'];

        // Levels completed before activities existed keep their stored grade.
        if ($activities === null && $this->fieldStudyLevelLocked($level)) {
            $stored     = FieldStudyGrade::where('student_id', $this->id)->where('level', $level)->first();
            $activities = $stored ? (float) $stored->grade : null;
        }

        if ($activities === null) {
            return null;
        }

        $passing = (float) config('grading.passing_grade', 75);
        $w       = GradingWeight::forStudent($this, "field_study_{$level}");
        $school  = null;
        $final   = $activities;

        if ($level === 2) {
            $form   = $this->fieldStudySchoolGrade;
            $school = $form && $form->confirmed_at !== null && $form->school_grade !== null
                ? (float) $form->school_grade
                : null;
            $final  = $school !== null
                ? round($activities * $w['activities'] + $school * $w['school'], 2)
                : null;
        }

        return [
            'level'         => $level,
            'activities'    => $activities,
            'university'    => $activities,
            'school'        => $school,
            'weights'       => $w,
            'summary'       => $summary,
            'final_grade'   => $final,
            'passing_grade' => $passing,
            'result'        => $final === null
                ? null
                : ($final >= $passing ? FieldStudyGrade::RESULT_PASSED : FieldStudyGrade::RESULT_FAILED),
        ];
    }

        /** Field Study total = (FS1 final + FS2 final) ÷ 2. Null until BOTH levels have a final grade. */
    public static function fieldStudyTotalFrom(?float $fs1, ?float $fs2): array
    {
        $passing = (float) config('grading.passing_grade', 75);
        $grade   = ($fs1 !== null && $fs2 !== null) ? round(($fs1 + $fs2) / 2, 2) : null;

        return [
            'fs1'           => $fs1,
            'fs2'           => $fs2,
            'grade'         => $grade,
            'passing_grade' => $passing,
            'result'        => $grade === null
                ? null
                : ($grade >= $passing ? FieldStudyGrade::RESULT_PASSED : FieldStudyGrade::RESULT_FAILED),
        ];
    }

    public function fieldStudyTotal(): array
    {
        return static::fieldStudyTotalFrom(
            $this->fieldStudyBreakdown(1)['final_grade'] ?? null,
            $this->fieldStudyBreakdown(2)['final_grade'] ?? null
        );
    }

    /** Re-compute and store the grade snapshot (field_study_grades) for a level. Locked levels are left alone. */
    public function syncFieldStudyResult(int $level, ?int $userId = null): void
    {
        $this->unsetRelation('fieldStudyGrades');
        $this->unsetRelation('fieldStudySchoolGrade');

        if ($this->fieldStudyLevelLocked($level)) {
            return;
        }

        $b     = $this->fieldStudyBreakdown($level);
        $grade = FieldStudyGrade::where('student_id', $this->id)->where('level', $level)->first();

        if (! $b) {
            $grade?->delete();   // nothing is checked any more

            return;
        }

        $grade ??= new FieldStudyGrade(['student_id' => $this->id, 'level' => $level]);

        $grade->forceFill([
            'grade'         => $b['activities'],
            'grade_source'  => 'activities',
            'school_grade'  => $b['school'],
            'final_grade'   => $b['final_grade'],
            'passing_grade' => $b['passing_grade'],
            'result'        => $b['result'],
            'graded_by'     => $userId ?? $grade->graded_by ?? auth()->id(),
            'graded_at'     => now(),
        ])->save();

        $this->unsetRelation('fieldStudyGrades');
    }

    /**
     * Passing needs the FULL required hours of the stage (config ojt.required_hours).
     * Field Study 1 and 2 share one hours total, so the check applies to the Field Study
     * pass (level 2) and to the Internship pass, not to the Field Study 1 clearance.
     * Returns null when the hours are done.
     */
    public function hoursPassBlocker(string $stage): ?string
    {
        $isInternship = $stage === 'Internship';
        $required     = (int) config('ojt.required_hours.' . ($isInternship ? 'internship' : 'field_study'));
        $rendered     = (float) ($isInternship ? $this->internship_hours : $this->field_study_hours);

        if (static::reached($rendered, $required)) {
            return null;
        }

        return sprintf(
            'The required %s hours are not complete yet (%s of %d hours).',
            $stage, static::hm($rendered), $required
        );
    }

    /** Why this Field Study level cannot be completed yet (null = it can). */
    public function fieldStudyPassBlocker(int $level): ?string
    {
        $this->unsetRelation('fieldStudyGrades');
        $this->unsetRelation('fieldStudySchoolGrade');

        $summary = Activity::summaryFor($this, 'Field Study', $level);

        if ($summary['total'] === 0 && ! $this->fieldStudyGrade($level)) {
            return "No Field Study {$level} activities are scheduled for this student yet.";
        }

        if (! $summary['required_done']) {
            return $summary['required_pending'] . ' required Field Study ' . $level
                . ($summary['required_pending'] === 1 ? ' activity is' : ' activities are') . ' not checked yet.';
        }

        $b = $this->fieldStudyBreakdown($level);

        if (! $b) {
            return "No Field Study {$level} activity has been checked yet.";
        }

        if ($level === 2 && ($hours = $this->hoursPassBlocker('Field Study'))) {
            return $hours;
        }

        if ($level === 2) {
            $form = $this->fieldStudySchoolGrade;

            if (! $form || ! $form->submitted_at) {
                return 'The school grading form (Total Points) has not been submitted by the Cooperating Teacher yet.';
            }

            if (! $form->hasSignedForm()) {
                return 'The signed evaluation form is missing.';
            }

            if ($form->confirmed_at === null) {
                return 'The coordinator has not confirmed the school grading form yet. Review it under Field Study Forms.';
            }
        }

               if ($level === 2) {
            $total = static::fieldStudyTotalFrom(
                $this->fieldStudyBreakdown(1)['final_grade'] ?? null,
                $b['final_grade']
            );

            if ($total['fs1'] === null) {
                return 'Field Study 1 has no final grade yet. The Field Study total needs both Field Study 1 and Field Study 2.';
            }

            if ($total['grade'] === null || $total['grade'] < $total['passing_grade']) {
                return sprintf(
                    'The Field Study total grade (%s) is below the passing grade of %s.',
                    $total['grade'] === null ? '—' : number_format($total['grade'], 2),
                    number_format($total['passing_grade'], 2)
                );
            }

            return null;
        }

        if ($b['final_grade'] === null || $b['final_grade'] < $b['passing_grade']) {
            return sprintf(
                'The final grade (%s) is below the passing grade of %s.',
                $b['final_grade'] === null ? '—' : number_format($b['final_grade'], 2),
                number_format($b['passing_grade'], 2)
            );
        }

        return null;
    }

    protected function assertCanCompleteFieldStudy(int $level): void
    {
        if ($message = $this->fieldStudyPassBlocker($level)) {
            throw new DomainException($message);
        }
    }

    /**
     * Coordinator clears Field Study 1. Unlocks Field Study 2.
     * Safe to call twice. Throws DomainException if FS1 is not graded/passed.
     */
    public function markFieldStudy1Completed(): void
    {
        if ($this->field_study_1_completed_at || $this->field_study_completed_at) {
            return;
        }

        $this->assertCanCompleteFieldStudy(1);

        $this->forceFill(['field_study_1_completed_at' => now()])->save();
    }

       /**
     * ONE shared way to complete Field Study (= FS2 done).
     * Only the coordinator's Pass Student button calls this.
     * Safe to call twice. Throws DomainException if the gate is not met.
     *
     * It does NOT unlock Internship. The Internship track is set by the
     * masterlist import or by the coordinator (program_type).
     */
public function markFieldStudyCompleted(): void
{
    if ($this->field_study_completed_at) {
        return;
    }

    $this->assertCanCompleteFieldStudy(2);

    DB::transaction(function () {
        $this->fieldStudyDeployment()->first()?->update([
            'completed_at' => now(),
            'status'       => 'completed',
        ]);

        $this->forceFill([
            'field_study_1_completed_at' => $this->field_study_1_completed_at ?? now(),
            'field_study_completed_at'   => now(),
        ])->save();
    });
}

    /**
     * Should "Select School" show in the student navigation?
     *
     * Visible once the requirements of the CURRENT stage are accepted, and it
     * disappears as soon as the coordinator approves the deployment.
     * Field Study 1 and 2 share one deployment, so it stays hidden for both.
     */
    public function getCanSeeSelectSchoolAttribute(): bool
    {
        $program = $this->active_stage;

        if ($program === 'Internship') {
            if (! $this->can_select_internship_school) {
                return false;
            }
        } else {
            if ($this->field_study_status !== 'accepted' || $this->field_study_completed_at !== null) {
                return false;
            }
        }

        return ! $this->deployments()
            ->where('program', $program)
            ->deployed()
            ->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Internship Stage
    |--------------------------------------------------------------------------
    */

    public function getInternshipStatusLabelAttribute(): string
    {
        return match ($this->internship_status) {
            'locked'                  => 'Locked',
            'pending_review'          => 'Pending Review',
            'requirements_incomplete' => 'Requirements Incomplete',
            'accepted'                => 'Accepted for Internship',
            'rejected'                => 'Rejected / Needs Correction',
            default                   => 'Locked',
        };
    }

    /**
     * The masterlist (or the coordinator, when creating the account) put this
     * student on the Internship track. Case and spacing are ignored.
     */
    public function getIsInternshipTrackAttribute(): bool
    {
        return strcasecmp(trim((string) $this->program_type), 'Internship') === 0;
    }

    /**
     * The Internship module is open to every student on the Internship track.
     * Field Study clearance is NOT required.
     */
    public function getIsInternshipUnlockedAttribute(): bool
    {
        return $this->is_internship_track;
    }

    /**
     * Valid once the coordinator has passed the student. The supervisor's
     * part is the confirmed evaluation, recorded at the same moment.
     */
    public function getIsInternshipValidAttribute(): bool
    {
        return $this->internship_completed_at !== null
            && $this->internship_coordinator_passed_at !== null
            && $this->internship_supervisor_passed_at !== null;
    }

    public function getHasCompletedFieldStudyAttribute(): bool
    {
        return $this->field_study_completed_at !== null;
    }

    /**
     * Student may pick an Internship school only after Internship is unlocked
     * and the initial Internship requirements are accepted.
     */
    public function getCanSelectInternshipSchoolAttribute(): bool
    {
        return $this->is_internship_unlocked
            && $this->internship_status === 'accepted'
            && $this->internship_completed_at === null;
    }

    public function hasAllRequiredApproved(string $stage, ?string $phase = null): bool
    {
        $required = RequirementDefinition::active()
            ->forStage($stage)
            ->appliesTo($this->id)
            ->where('is_required', true)
            ->when($phase === 'initial', fn ($q) => $q->where(
                fn ($p) => $p->where('phase', 'initial')->orWhereNull('phase')
            ))
            ->when($phase === 'ongoing', fn ($q) => $q->where('phase', 'ongoing'))
            ->pluck('id');

        if ($required->isEmpty()) {
            return true;
        }

        $approved = Requirement::where('student_id', $this->id)
            ->whereIn('requirement_definition_id', $required)
            ->where('status', 'approved')
            ->distinct()
            ->count('requirement_definition_id');

        return $approved >= $required->count();
    }

    /*
    |--------------------------------------------------------------------------
    | Internship pass (coordinator, based on the confirmed evaluation grade)
    |--------------------------------------------------------------------------
    */

    /**
     * The supervisor's confirmed (locked) evaluation for the student's
     * Internship deployment, or null if it is not confirmed yet.
     */
    public function confirmedInternshipEvaluation(?Deployment $deployment = null): ?Evaluation
    {
        $deployment ??= $this->internshipDeployment()->first();

        if (! $deployment) {
            return null;
        }

        // Final = the supervisor confirmed AND the coordinator confirmed the final evaluation.
        return Evaluation::where('student_id', $this->id)
            ->where('deployment_id', $deployment->id)
            ->whereNotNull('confirmed_at')
            ->whereNotNull('coordinator_confirmed_at')
            ->latest('coordinator_confirmed_at')
            ->first();
    }

    public function internshipPassBlocker(): ?string
    {
        if ($this->internship_completed_at) {
            return 'This student has already completed the Internship.';
        }

        if (! $this->is_internship_unlocked || $this->internship_status !== 'accepted') {
            return 'The student has not been accepted for Internship.';
        }

        $deployment = $this->internshipDeployment()->first();

        if (! $deployment || ! $deployment->is_approved) {
            return 'The student has no active, approved Internship deployment.';
        }

        if (! $this->hasAllRequiredApproved('Internship', 'initial')) {
            return 'All required Internship requirements must be approved first.';
        }

        if ($hours = $this->hoursPassBlocker('Internship')) {
            return $hours;
        }

        $evaluation = $this->confirmedInternshipEvaluation($deployment);

        if (! $evaluation) {
            $latest = Evaluation::where('student_id', $this->id)
                ->where('deployment_id', $deployment->id)->latest('id')->first();

            return match (true) {
                ! $latest                => 'The supervisor has not evaluated this student yet.',
                ! $latest->isConfirmed() => 'The supervisor has not confirmed the final evaluation yet.',
                default                  => 'The coordinator has not confirmed the final evaluation yet. Open the Internship result to confirm it.',
            };
        }

                // Passing needs the coordinator's activity grade. Confirming the final
        // evaluation does not, so the coordinator can confirm first and pass later.
        $activities = Activity::summaryFor($this, 'Internship');

        if ($activities['total'] === 0) {
            return 'No Internship activities are scheduled for this student yet.';
        }

        if ($activities['checked'] === 0) {
            return 'No Internship activity has been graded yet. Grade the Internship activities first.';
        }

        if (! $activities['required_done']) {
            return $activities['required_pending'] . ' required Internship '
                . ($activities['required_pending'] === 1 ? 'activity is' : 'activities are')
                . ' not graded yet.';
        }

        if ($evaluation->result !== Evaluation::RESULT_PASSED) {
            return sprintf(
                'The final grade (%s) is below the passing grade of %s. The student cannot be passed.',
                number_format((float) $evaluation->final_grade, 2),
                number_format((float) $evaluation->passing_grade, 2)
            );
        }

        return null;
    }

    protected function assertCanPassInternship(): void
    {
        if ($message = $this->internshipPassBlocker()) {
            throw new DomainException($message);
        }
    }

    /**
     * Coordinator pass. This alone completes the Internship, because the
     * supervisor's part is the confirmed evaluation, which is recorded here
     * as the supervisor's pass.
     */
    public function getIsInternshipPassPendingAttribute(): bool
    {
        return $this->internship_coordinator_passed_at !== null
            && $this->internship_supervisor_passed_at === null
            && $this->internship_completed_at === null;
    }

    /** Students whose completion request is waiting for this supervisor (Supervisor id). */
    public function scopeAwaitingSupervisorPass($q, int $supervisorId)
    {
        return $q->whereNotNull('internship_coordinator_passed_at')
            ->whereNull('internship_supervisor_passed_at')
            ->whereNull('internship_completed_at')
            ->whereHas('deployments', fn ($d) => $d
                ->where('supervisor_id', $supervisorId)
                ->where('program', 'Internship')
                ->whereNull('completed_at')
                ->where('status', '!=', 'cancelled'));
    }

    /**
     * Step 1: coordinator pass. This does NOT complete the Internship.
     * It sends the completion request to the supervisor.
     * Blocked by internshipPassBlocker() (so a failing grade never sends a request).
     */
    public function passInternshipAsCoordinator(int $coordinatorId): void
    {
        $this->assertCanPassInternship();

        $this->forceFill([
            'internship_coordinator_passed_at' => now(),
            'internship_coordinator_passed_by' => $coordinatorId,
        ])->save();
    }

    /**
     * Step 2: supervisor pass. Only after the coordinator's request.
     * Re-checks the grade, then completes the Internship.
     */
    public function passInternshipAsSupervisor(int $supervisorId): void
    {
        if ($this->internship_completed_at) {
            throw new DomainException('This student has already completed the Internship.');
        }

        if (! $this->is_internship_pass_pending) {
            throw new DomainException('The coordinator has not sent a completion request for this student yet.');
        }

        $this->assertCanPassInternship();

        DB::transaction(function () use ($supervisorId) {
            $this->forceFill([
                'internship_supervisor_passed_at' => now(),
                'internship_supervisor_passed_by' => $supervisorId,
            ])->save();

            $this->finalizeInternshipIfBothPassed();
        });
    }

    /**
     * Cancel a pending completion request (used when the coordinator reopens
     * the evaluation). Does nothing if there is no pending request.
     */
    public function cancelInternshipPassRequest(): void
    {
        if (! $this->is_internship_pass_pending) {
            return;
        }

        $this->forceFill([
            'internship_coordinator_passed_at' => null,
            'internship_coordinator_passed_by' => null,
        ])->save();
    }

           /**
     * Archive after completion. Same columns as the Admin archive, so Restore still works.
     * $reason: 'fs_completed' (Field Study done) or 'passed' (Internship done).
     * Nothing is deleted. The login is blocked by setting users.status = false.
     * Call it inside DB::transaction().
     */
    public function archiveAfterCompletion(string $reason, ?string $batch = null): void
    {
        if ($this->archived_at !== null) {
            return;
        }

        $user  = $this->user;
        $stage = $reason === 'passed' ? 'Internship' : 'Field Study';

        $this->forceFill([
            'archived_at'                => now(),
            'archived_by'                => null,
            'archive_reason'             => $reason,
            'archive_remarks'            => "{$stage} completed (automatic archive)",
            'archive_batch'              => $batch ?? (string) \Illuminate\Support\Str::uuid(),
            'user_status_before_archive' => $user ? (bool) $user->status : null,
        ])->save();

        $user?->update(['status' => false]);
    }
    protected function finalizeInternshipIfBothPassed(): void
    {
        if (! $this->internship_coordinator_passed_at || ! $this->internship_supervisor_passed_at) {
            return;
        }

        $this->internshipDeployment()->first()?->update([
            'completed_at' => now(),
            'status'       => 'completed',
        ]);

        $this->forceFill([
            'internship_completed_at' => now(),
            'status'                  => 'completed',
        ])->save();
    }
}
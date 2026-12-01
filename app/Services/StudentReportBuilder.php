<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityPeriod;
use App\Models\ActivityScore;
use App\Models\ActivitySubmission;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the InternTrack student report.
 * It only READS existing model logic (Student, Activity, Evaluation), so the
 * report never disagrees with the Grades and Activities pages.
 */
class StudentReportBuilder
{
    /** $full = false gives only the counts the list page needs. */
    public function build(Student $s, bool $full = true): array
    {
        $stage        = $s->active_stage;               // 'Internship' | 'Field Study'
        $isInternship = $stage === 'Internship';

        $relation   = $isInternship ? $s->internshipDeployment() : $s->fieldStudyDeployment();
        $deployment = $relation->with(['partnerSchool', 'supervisor'])->first()
            ?? $s->deployments()->where('program', $stage)->where('status', '!=', 'cancelled')
                ->with(['partnerSchool', 'supervisor'])->latest('id')->first();

        $target = (int) config('ojt.required_hours.' . ($isInternship ? 'internship' : 'field_study'));
        $hours  = (float) ($isInternship ? $s->internship_hours : $s->field_study_hours);

        $requirements = $this->requirements($s, $stage);
        $activities   = $this->activities($s, $stage);

        $report = [
            'student'       => $s,
            'stage'         => $stage,
            'is_internship' => $isInternship,
            'generated_at'  => now(),
            'deployment'    => $deployment,
            'school_name'   => $deployment?->partnerSchool?->school_name,
            'supervisor'    => $this->personName($deployment?->supervisor),
            'hours'         => [
                'label'    => Student::hm($hours),
                'required' => $target,
                'percent'  => Student::percent($hours, $target),
                'reached'  => Student::reached($hours, $target),
            ],
            'requirements'  => $requirements,
            'activities'    => $activities,
            'counts'        => [
                'missing_requirements' => $requirements['missing_once'],
                'missing_ongoing'      => $requirements['missing_ongoing'],
                'activities_missing'   => $activities['summary_missing'],
                'activities_waiting'   => $activities['waiting'],
            ],
        ];

        if (! $full) {
            return $report;
        }

        $report['attendance'] = $this->attendance($s, $stage);
        $report['grades']     = $this->grades($s, $isInternship);
        $report['form']       = $isInternship ? null : $s->fieldStudySchoolGrade;
        $report['blockers']   = $this->blockers($s, $isInternship);

        return $report;
    }

    /* ------------------------------ Requirements ------------------------------ */

    protected function requirements(Student $s, string $stage): array
    {
        $defs = RequirementDefinition::active()->forStage($stage)->appliesTo($s->id)->orderBy('id')->get();

        // Initial + final (terminal): one file per definition.
        $once = $defs->filter(fn ($d) => $d->phase !== 'ongoing')->values();
        $subs = Requirement::where('student_id', $s->id)->whereNull('week_number')
            ->whereIn('requirement_definition_id', $once->pluck('id'))
            ->orderBy('id')->get()->keyBy('requirement_definition_id');

        $onceRows = $once->map(function ($d) use ($subs) {
            $sub = $subs->get($d->id);

            return [
                'name'      => $d->name,
                'phase'     => $d->phase === 'terminal' ? 'Final' : 'Initial',
                'required'  => (bool) $d->is_required,
                'status'    => $sub?->status ?? 'missing',
                'submitted' => $sub?->submitted_at,
                'remarks'   => $sub?->remarks,
            ];
        })->all();

        $missingOnce = collect($onceRows)->filter(fn ($r) => $r['required'] && $r['status'] === 'missing')->count();

        $ongoingRows    = $this->ongoing($s, $stage, $defs->where('phase', 'ongoing')->values());
        $missingOngoing = collect($ongoingRows)->where('required', true)->sum('missing_count');

        return [
            'once'            => $onceRows,
            'ongoing'         => $ongoingRows,
            'missing_once'    => $missingOnce,
            'missing_ongoing' => (int) $missingOngoing,
        ];
    }

    /** Ongoing requirements: every slot whose date has arrived and has no file. */
    protected function ongoing(Student $s, string $stage, Collection $defs): array
    {
        if ($defs->isEmpty()) {
            return [];
        }

        $year = Activity::schoolYearFor($s, $stage);

        $subs = Requirement::where('student_id', $s->id)->whereNotNull('week_number')
            ->whereIn('requirement_definition_id', $defs->pluck('id'))->get()
            ->keyBy(fn ($r) => "{$r->requirement_definition_id}|{$r->week_number}|{$r->day_of_week}");

        $today   = Carbon::today();
        $periods = [];
        $out     = [];

        foreach ($defs as $d) {
            // ASSUMPTION (see chat): Requirement stage dates resolve like ActivityPeriod::resolve.
            $period = $periods[$d->period_key] ??= StagePeriod::resolve($year, $d->period_key);

            $due = $submitted = $approved = $rejected = 0;
            $missing = [];

            foreach ($this->slots($d, $period) as $slot) {
                if ($slot['date']->gt($today)) {
                    continue;
                }

                $due++;
                $sub = $subs->get("{$d->id}|{$slot['week']}|{$slot['day']}");

                if (! $sub) {
                    $missing[] = 'Wk ' . $slot['week']
                        . ($slot['day'] === RequirementSchedule::ANY_DAY ? '' : ' ' . ucfirst(substr($slot['day'], 0, 3)));
                    continue;
                }

                $submitted++;
                $approved += $sub->status === 'approved' ? 1 : 0;
                $rejected += $sub->status === 'rejected' ? 1 : 0;
            }

            $out[] = [
                'name'          => $d->name,
                'level'         => $d->level,
                'required'      => (bool) $d->is_required,
                'due'           => $due,
                'submitted'     => $submitted,
                'approved'      => $approved,
                'rejected'      => $rejected,
                'missing_count' => count($missing),
                'missing'       => $missing,
            ];
        }

        return $out;
    }

    /** Same slot rule as Activity::slots(), for requirement definitions. */
    protected function slots(RequirementDefinition $d, StagePeriod $period): array
    {
        if (! $period->isConfigured()) {
            return [];
        }

        $any   = RequirementSchedule::ANY_DAY;
        $slots = [];

        for ($n = 1; $n <= RequirementSchedule::MAX_WEEKS && $period->containsWeek($n); $n++) {
            if ($d->is_per_week) {
                if ($d->isScheduledFor($n, $any)) {
                    $slots[] = ['week' => $n, 'day' => $any, 'date' => $period->weekStart($n)];
                }
                continue;
            }

            foreach (Deployment::DAYS as $day) {
                $date = $period->slotDate($n, $day);

                if ($date && $period->containsDate($date) && $d->isScheduledFor($n, $day)) {
                    $slots[] = ['week' => $n, 'day' => $day, 'date' => $date];
                }
            }
        }

        return $slots;
    }

    /* -------------------------------- Activities -------------------------------- */

    protected function activities(Student $s, string $stage): array
    {
        $levels = $stage === 'Internship' ? [null] : [1, 2];
        $rows   = [];

        foreach ($levels as $level) {
            $period = ActivityPeriod::resolve(Activity::schoolYearFor($s, $stage), StagePeriod::keyFor($stage, $level));

            $acts = Activity::active()->forStage($stage)->forLevel($level)->appliesTo($s->id)
                ->with('schedules')->orderBy('name')->get();

            if ($acts->isEmpty()) {
                continue;
            }

            $scores = ActivityScore::where('student_id', $s->id)->whereIn('activity_id', $acts->pluck('id'))->get();
            $subs   = ActivitySubmission::where('student_id', $s->id)->whereIn('activity_id', $acts->pluck('id'))->get();

            $slotRows = collect(Activity::buildWeeks($period, $acts, $scores, $subs))->flatMap(fn ($w) => $w['rows']);

            foreach ($acts as $a) {
                $mine = $slotRows->filter(fn ($r) => $r['activity']->id === $a->id);
                $due  = $mine->filter(fn ($r) => $r['opened']);

                $checked = $mine->filter(fn ($r) => $r['score'])->count();
                $earned  = $mine->sum(fn ($r) => (float) ($r['score']->earned_points ?? 0));

                $rows[] = [
                    'name'          => $a->name,
                    'level'         => $level,
                    'required'      => (bool) $a->is_required,
                    'max'           => (int) round((float) $a->max_points),
                    'slots'         => $mine->count(),
                    'due'           => $due->count(),
                    'checked'       => $checked,
                    'earned'        => round($earned, 2),
                    'possible'      => round($checked * (float) $a->max_points, 2),
                    'waiting'       => $due->filter(fn ($r) => ! $r['score'] && $r['submission']?->needs_review)->count(),
                    'sent_back'     => $due->filter(fn ($r) => ! $r['score'] && $r['submission']?->status === ActivitySubmission::STATUS_REJECTED)->count(),
                    'not_submitted' => $due->filter(fn ($r) => ! $r['score'] && ! $r['submission'])->count(),
                ];
            }
        }

        $c = collect($rows);

        return [
            'rows'            => $rows,
            'overall'         => $stage === 'Internship' ? Activity::summaryFor($s, 'Internship') : null,
            'summary_missing' => (int) $c->where('required', true)->sum('not_submitted'),
            'waiting'         => (int) $c->sum('waiting'),
        ];
    }

    /* --------------------------- Attendance, grades, blockers --------------------------- */

    protected function attendance(Student $s, string $stage): array
    {
        $g = DailyLog::query()
            ->where('student_id', $s->id)
            ->whereHas('deployment', fn ($d) => $d->where('program', $stage))
            ->selectRaw('status, COUNT(*) AS c, COALESCE(SUM(hours_rendered),0) AS h')
            ->groupBy('status')->get()->keyBy('status');

        $waiting = [DailyLog::STATUS_WAITING_HEAD, DailyLog::STATUS_WAITING_TIMEOUT, DailyLog::STATUS_AWAITING_TEACHER];

        return [
            'days_counted'  => (int) ($g[DailyLog::STATUS_COMPLETED]->c ?? 0),
            'hours_counted' => round((float) ($g[DailyLog::STATUS_COMPLETED]->h ?? 0), 2),
            'waiting'       => (int) collect($waiting)->sum(fn ($k) => $g[$k]->c ?? 0),
            'expired'       => (int) ($g[DailyLog::STATUS_EXPIRED]->c ?? 0),
            'cancelled'     => (int) ($g[DailyLog::STATUS_CANCELLED]->c ?? 0),
        ];
    }

    protected function grades(Student $s, bool $isInternship): array
    {
        $showFs = ! $isInternship || $s->has_field_study_history;

        $fs1 = $showFs ? $s->fieldStudyBreakdown(1) : null;
        $fs2 = $showFs ? $s->fieldStudyBreakdown(2) : null;

        return [
            'show_fs'    => $showFs,
            'fs1'        => $fs1,
            'fs2'        => $fs2,
            'fs_total'   => $showFs ? Student::fieldStudyTotalFrom($fs1['final_grade'] ?? null, $fs2['final_grade'] ?? null) : null,
            'internship' => $isInternship ? $s->internshipGradeBreakdown() : null,
        ];
    }

    /** Why the student cannot be passed yet (same messages as the Pass buttons). */
    protected function blockers(Student $s, bool $isInternship): array
    {
        if ($isInternship) {
            return array_values(array_filter([$s->internshipPassBlocker()]));
        }

        if ($s->field_study_completed_at) {
            return [];
        }

        return array_values(array_filter([
            $s->field_study_1_completed_at ? null : $s->fieldStudyPassBlocker(1),
            $s->fieldStudyPassBlocker(2),
        ]));
    }

    protected function personName($m): ?string
    {
        if (! $m) {
            return null;
        }

        return ($m->full_name ?? $m->name ?? trim(($m->first_name ?? '') . ' ' . ($m->last_name ?? ''))) ?: null;
    }
}
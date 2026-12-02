<?php

namespace App\Providers;

use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\HeadUnavailabilityReport;
use App\Models\OtherEvaluatorResult;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\SurpriseVisitRequest;
use App\Notifications\StaffNotice;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class SupervisorNoticeServiceProvider extends ServiceProvider
{
    /** Students assigned during this request: supervisor id => [deployment id => deployment id]. Sent as ONE notice per supervisor. */
    private array $assigned = [];

    /** Registers a model event whose body can never break the action that fired it. */
    private function on(string $model, string $event, callable $handler): void
    {
        $model::$event(function ($record) use ($handler) {
            try {
                $handler($record);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** Looks up the text in config/supervisor_notices.php, fills the {placeholders} and sends it to the given supervisors. */
    private function say($supervisors, string $key, array $vars, string $url): void
    {
        $text = (config('supervisor_notices') ?? [])[$key] ?? null;

        if (! is_array($text)) {
            return;
        }

        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        StaffNotice::toSupervisors($supervisors, strtr($text[0], $replace), strtr($text[1], $replace), $url);
    }

    private function queueAssignment(Deployment $d): void
    {
        $first = empty($this->assigned);

        $this->assigned[$d->supervisor_id][$d->id] = $d->id;

        if ($first) {
            app()->terminating(function () {
                $batch          = $this->assigned;
                $this->assigned = [];

                foreach ($batch as $supervisorId => $deploymentIds) {
                    try {
                        $this->sendAssigned((int) $supervisorId, array_values($deploymentIds));
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        }
    }

    private function sendAssigned(int $supervisorId, array $deploymentIds): void
    {
        $supervisor = Supervisor::with('user')->find($supervisorId);

        if (! $supervisor) {
            return;
        }

        $url = route('supervisor.students.index');

        if (count($deploymentIds) === 1) {
            $d = Deployment::with(['student', 'partnerSchool'])->find($deploymentIds[0]);

            $this->say([$supervisor], 'deployment.assigned_one', [
                'student' => $d?->student?->full_name ?? 'A student',
                'school'  => $d?->partnerSchool?->school_name ?? 'a partner school',
                'program' => $d?->program ?? '',
            ], $url);

            return;
        }

        $this->say([$supervisor], 'deployment.assigned_many', ['count' => count($deploymentIds)], $url);
    }

    public function boot(): void
    {
        /* ------------------------------ Placement -----------------------------
         | A deployment gets this supervisor (approved, assigned, reassigned or
         | created already approved). Bulk actions become ONE notice.
         */
        $this->on(Deployment::class, 'created', function (Deployment $d) {
            if ($d->supervisor_id && $d->status !== 'cancelled') {
                $this->queueAssignment($d);
            }
        });

        $this->on(Deployment::class, 'updated', function (Deployment $d) {
            if ($d->wasChanged('supervisor_id')
                && $d->supervisor_id
                && $d->status !== 'cancelled'
                && ! $d->completed_at) {
                $this->queueAssignment($d);
            }
        });

        /* --------------------------- Surprise visits -------------------------- */

        $this->on(SurpriseVisitRequest::class, 'created', function (SurpriseVisitRequest $v) {
            $v->loadMissing('supervisor.user', 'partnerSchool');

            $this->say([$v->supervisor], 'visit.requested', [
                'school' => $v->partnerSchool?->school_name ?? 'a partner school',
                'note'   => Str::limit((string) $v->note, 120),
            ], route('supervisor.reports.index', ['tab' => 'visits']));
        });

        $this->on(SurpriseVisitRequest::class, 'updated', function (SurpriseVisitRequest $v) {
            if (! $v->wasChanged('status') || $v->status !== SurpriseVisitRequest::STATUS_CANCELLED) {
                return;
            }

            $v->loadMissing('supervisor.user', 'partnerSchool');

            $this->say([$v->supervisor], 'visit.cancelled', [
                'school' => $v->partnerSchool?->school_name ?? 'a partner school',
            ], route('supervisor.reports.index', ['tab' => 'visits']));
        });

        /* ------------------------------ Internship ---------------------------- */

        // The coordinator passed the student: the supervisor's final pass is needed.
        $this->on(Student::class, 'updated', function (Student $s) {
            if (! $s->wasChanged('internship_coordinator_passed_at')
                || ! $s->internship_coordinator_passed_at
                || $s->internship_supervisor_passed_at
                || $s->internship_completed_at) {
                return;
            }

            $deployment = $s->internshipDeployment()->with('supervisor.user')->first();

            $this->say([$deployment?->supervisor], 'internship.pass_requested', [
                'student' => $s->full_name,
            ], route('supervisor.internship-passing-requests.index'));
        });

        // The coordinator reopened the evaluation: the supervisor must confirm it again.
        $this->on(Evaluation::class, 'updated', function (Evaluation $e) {
            if (! $e->wasChanged('reopened_at') || ! $e->reopened_at) {
                return;
            }

            $e->loadMissing('student', 'supervisor.user');

            $this->say([$e->supervisor], 'evaluation.reopened', [
                'student' => $e->student?->full_name ?? 'a student',
                'reason'  => trim((string) $e->reopen_reason) ?: 'No reason given.',
            ], route('supervisor.evaluations.index'));
        });

        // An evaluator (code login) submitted or changed a grade. Coordinator corrections stay silent.
        $evaluatorNotice = function (OtherEvaluatorResult $r, string $key) {
            $r->loadMissing('student', 'deployment.supervisor.user');

            $evaluation = $r->currentEvaluation();

            $this->say([$r->deployment?->supervisor], $key, [
                'evaluator' => trim($r->evaluator_name . ($r->evaluator_role ? " ({$r->evaluator_role})" : '')),
                'student'   => $r->student?->full_name ?? 'a student',
            ], $evaluation
                ? route('supervisor.evaluations.other-evaluator-results.index', $evaluation)
                : route('supervisor.evaluations.index'));
        };

        $this->on(OtherEvaluatorResult::class, 'created', function (OtherEvaluatorResult $r) use ($evaluatorNotice) {
            if (request()->routeIs('evaluator.submit')) {
                $evaluatorNotice($r, 'evaluator.submitted');
            }
        });

        $this->on(OtherEvaluatorResult::class, 'updated', function (OtherEvaluatorResult $r) use ($evaluatorNotice) {
            if (request()->routeIs('evaluator.submit') && $r->wasChanged('final_grade')) {
                $evaluatorNotice($r, 'evaluator.edited');
            }
        });

        /* ------------------------------- Reports ------------------------------ */

        // A Cooperating Teacher report goes to every supervisor with an open student at that school.
        $this->on(HeadUnavailabilityReport::class, 'created', function (HeadUnavailabilityReport $report) {
            if ($report->reporter_type !== HeadUnavailabilityReport::REPORTER_TEACHER || ! $report->partner_school_id) {
                return;
            }

            $supervisorIds = Deployment::open()
                ->where('partner_school_id', $report->partner_school_id)
                ->whereNotNull('supervisor_id')
                ->pluck('supervisor_id')
                ->unique();

            $report->loadMissing('partnerSchool');

            $this->say(Supervisor::with('user')->whereIn('id', $supervisorIds)->get(), 'report.teacher', [
                'reporter' => $report->reporter_name,
                'school'   => $report->partnerSchool?->school_name ?? 'a partner school',
                'subject'  => $report->display_title,
            ], route('supervisor.reports.index'));
        });
    }
}
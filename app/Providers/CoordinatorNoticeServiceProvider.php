<?php

namespace App\Providers;

use App\Models\ActivitySubmission;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\FieldStudyRequest;
use App\Models\FieldStudySchoolGrade;
use App\Models\HeadUnavailabilityReport;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\Student;
use App\Models\StudentHeadAssignment;
use App\Notifications\StaffNotice;
use Illuminate\Support\ServiceProvider;

class CoordinatorNoticeServiceProvider extends ServiceProvider
{
    /** Attendance entries that expired during this request: log id => student id. Sent as ONE notice. */
    private array $expiredLogs = [];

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

    /** Looks up the text in config/staff_notices.php, fills the {placeholders} and sends it to every active coordinator. */
    private function say(string $key, array $vars, string $url): void
    {
        $text = (config('staff_notices') ?? [])[$key] ?? null;

        if (! is_array($text)) {
            return;
        }

        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        StaffNotice::toCoordinators(strtr($text[0], $replace), strtr($text[1], $replace), $url);
    }

    private function actedByStudent(): bool
    {
        return auth()->check() && auth()->user()->role === 'student';
    }

    /** Has the student sent a file for EVERY required document of this phase (initial or terminal)? */
    private function allRequiredSubmitted(Student $student, string $stage, string $phase): bool
    {
        $required = RequirementDefinition::active()
            ->forStage($stage)
            ->when($phase === 'terminal', fn ($q) => $q->terminal(), fn ($q) => $q->initial())
            ->appliesTo($student->id)
            ->where('is_required', true)
            ->pluck('id');

        if ($required->isEmpty()) {
            return false;
        }

        $done = Requirement::where('student_id', $student->id)
            ->whereNull('week_number')
            ->whereIn('requirement_definition_id', $required)
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->whereIn('status', [
                Requirement::STATUS_PENDING,
                Requirement::STATUS_RESUBMITTED,
                Requirement::STATUS_APPROVED,
            ])
            ->distinct()
            ->count('requirement_definition_id');

        return $done >= $required->count();
    }

    private function sendExpired(array $logs): void
    {
        if (empty($logs)) {
            return;
        }

        $url = route('coordinator.expired.index');

        if (count($logs) === 1) {
            $student = Student::find(reset($logs));

            $this->say('attendance.expired_one', ['student' => $student?->full_name ?? 'A student'], $url);

            return;
        }

        $this->say('attendance.expired_many', ['count' => count($logs)], $url);
    }

    public function boot(): void
    {
        /* ---------------------------- Requirements ----------------------------
         | Only two cases: a rejected document is sent again, or the LAST required
         | document of a set is submitted (everything is ready to check).
         */
        $this->on(Requirement::class, 'saved', function (Requirement $r) {
            $r->loadMissing('requirementDefinition', 'student');

            $definition = $r->requirementDefinition;
            $student    = $r->student;

            if (! $definition || ! $student) {
                return;
            }

            $stage = $definition->stage;
            $phase = $definition->phase ?: 'initial';
            $url   = route('coordinator.requirements.review.show', ['student' => $student->id, 'stage' => $stage]);
            $vars  = ['student' => $student->full_name, 'stage' => $stage, 'name' => $definition->name];

            if ($r->wasChanged('status') && $r->status === Requirement::STATUS_RESUBMITTED) {
                $this->say('requirement.resubmitted', $vars, $url);

                return;
            }

            if ($r->wasRecentlyCreated
                && $r->status === Requirement::STATUS_PENDING
                && in_array($phase, ['initial', 'terminal'], true)
                && $definition->is_required
                && $this->allRequiredSubmitted($student, $stage, $phase)) {
                $this->say("requirement.ready_{$phase}", $vars, $url);
            }
        });

        /* ----------------------------- Activities ----------------------------- */

        $this->on(ActivitySubmission::class, 'saved', function (ActivitySubmission $sub) {
            $sub->loadMissing('student', 'activity');

            $student  = $sub->student;
            $activity = $sub->activity;

            if (! $student || ! $activity) {
                return;
            }

            $key = match (true) {
                $sub->wasChanged('status') && $sub->status === ActivitySubmission::STATUS_RESUBMITTED => 'activity.resubmitted',
                $sub->wasRecentlyCreated && $sub->status === ActivitySubmission::STATUS_PENDING       => 'activity.submitted',
                default                                                                                => null,
            };

            if (! $key) {
                return;
            }

            $this->say($key, [
                'student' => $student->full_name,
                'name'    => $activity->name,
                'stage'   => $activity->stage,
            ], route('coordinator.activities.student', array_filter([
                'student' => $student->id,
                'stage'   => $activity->stage,
                'level'   => $activity->level,
                'week'    => $sub->week_number,
            ])));
        });

        /* ------------------------------ Deployment ----------------------------
         | Only when the STUDENT chose or changed the school (not the coordinator's own edits).
         */
        $this->on(Deployment::class, 'created', function (Deployment $d) {
            if (! $this->actedByStudent() || $d->supervisor_id) {
                return;
            }

            $d->loadMissing('student', 'partnerSchool');

            $this->say('deployment.requested', [
                'student' => $d->student?->full_name ?? 'A student',
                'school'  => $d->partnerSchool?->school_name ?? 'a partner school',
                'program' => $d->program,
            ], route('coordinator.deployments.index'));
        });

        $this->on(Deployment::class, 'updated', function (Deployment $d) {
            if (! $this->actedByStudent() || $d->supervisor_id || ! $d->wasChanged('partner_school_id')) {
                return;
            }

            $d->loadMissing('student', 'partnerSchool');

            $this->say('deployment.changed', [
                'student' => $d->student?->full_name ?? 'A student',
                'school'  => $d->partnerSchool?->school_name ?? 'a partner school',
                'program' => $d->program,
            ], route('coordinator.deployments.index'));
        });

        /* ------------------- Field Study request and grading form ------------- */

        $this->on(FieldStudyRequest::class, 'created', function (FieldStudyRequest $request) {
            $request->loadMissing('student');

            $this->say('fsrequest.created', [
                'student' => $request->student?->full_name ?? 'A student',
            ], route('coordinator.field-study-requests.index'));
        });

        $this->on(FieldStudySchoolGrade::class, 'created', function (FieldStudySchoolGrade $form) {
            if (! $form->submitted_at) {
                return;
            }

            $form->loadMissing('student');

            $this->say('fsform.submitted', [
                'student' => $form->student?->full_name ?? 'a student',
            ], route('coordinator.field-study-forms.show', $form->student_id));
        });

        $this->on(FieldStudySchoolGrade::class, 'updated', function (FieldStudySchoolGrade $form) {
            if (! $form->wasChanged('submitted_at') || ! $form->submitted_at) {
                return;
            }

            $form->loadMissing('student');

            $this->say(
                $form->getOriginal('returned_at') !== null ? 'fsform.resubmitted' : 'fsform.submitted',
                ['student' => $form->student?->full_name ?? 'a student'],
                route('coordinator.field-study-forms.show', $form->student_id)
            );
        });

        /* --------------------------- Internship ------------------------------ */

        $this->on(Evaluation::class, 'updated', function (Evaluation $e) {
            if (! $e->wasChanged('confirmed_at') || ! $e->confirmed_at) {
                return;
            }

            $e->loadMissing('student');

            $this->say('evaluation.confirmed', [
                'student' => $e->student?->full_name ?? 'a student',
            ], route('coordinator.grades.internship.show', $e->student_id));
        });

        $this->on(Student::class, 'updated', function (Student $s) {
            if ($s->wasChanged('internship_completed_at') && $s->internship_completed_at) {
                $this->say('internship.completed', [
                    'student' => $s->full_name,
                ], route('coordinator.students.show', $s->id));
            }
        });

        /* ----------------------------- Attendance ----------------------------
         | Expired entries are collected and sent as ONE notice after the response.
         */
        $this->on(DailyLog::class, 'updated', function (DailyLog $log) {
            if (! $log->wasChanged('status') || $log->status !== DailyLog::STATUS_EXPIRED) {
                return;
            }

            $first = empty($this->expiredLogs);

            $this->expiredLogs[$log->id] = $log->student_id;

            if ($first) {
                app()->terminating(function () {
                    $logs              = $this->expiredLogs;
                    $this->expiredLogs = [];

                    try {
                        $this->sendExpired($logs);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            }
        });

        /* ------------------------ Reports and Student Heads ------------------- */

        $this->on(HeadUnavailabilityReport::class, 'created', function (HeadUnavailabilityReport $report) {
            $report->loadMissing('partnerSchool');

            $headUnavailable = $report->category === HeadUnavailabilityReport::CATEGORY_HEAD_UNAVAILABLE;

            $this->say($headUnavailable ? 'report.head_unavailable' : 'report.new', [
                'reporter'      => $report->reporter_name,
                'reporter_role' => $report->reporter_label,
                'reason'        => $report->reason_label,
                'subject'       => $report->display_title,
                'school'        => $report->partnerSchool?->school_name ?? 'a partner school',
                'program'       => $report->program,
                'block'         => $report->block,
            ], $headUnavailable
                ? route('coordinator.student-heads.index')
                : route('coordinator.reports.index'));
        });

        $this->on(StudentHeadAssignment::class, 'updated', function (StudentHeadAssignment $a) {
            if (! $a->wasChanged('flagged_at') || ! $a->flagged_at) {
                return;
            }

            $a->loadMissing('student', 'partnerSchool');

            $this->say('head.flagged', [
                'student' => $a->student?->full_name ?? 'The Student Head',
                'school'  => $a->partnerSchool?->school_name ?? 'a partner school',
                'program' => $a->program,
                'block'   => $a->block,
            ], route('coordinator.student-heads.index'));
        });
    }
}
<?php

namespace App\Providers;

use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\ObservationSchedule;
use Carbon\Carbon;
use App\Models\Evaluation;
use App\Models\Requirement;
use App\Models\Student;
use App\Models\StudentHeadAssignment;
use App\Notifications\StudentNotice;
use Illuminate\Support\ServiceProvider;
use App\Models\ActivityScore;
use App\Models\ActivitySubmission;
use App\Models\FieldStudySchoolGrade;

class StudentNoticeServiceProvider extends ServiceProvider
{
    /** Looks up the text in config/student_notices.php, fills the {placeholders} and sends it. */
       /** Looks up the text in config/student_notices.php, fills the {placeholders} and sends it. */
    private function say(?Student $student, string $key, array $vars = [], ?string $url = null): void
    {
        $text = (config('student_notices') ?? [])[$key] ?? null;

        if (! $student || ! is_array($text)) {
            return;
        }

        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        StudentNotice::send($student, strtr($text[0], $replace), strtr($text[1], $replace), $url, $key);
    }

    private function reasonOf(?string $reason): string
    {
        $reason = trim((string) $reason);

        return $reason !== '' ? $reason : 'No reason given.';
    }

    public function boot(): void
    {
        /* ------------------------- Requirements ------------------------- */

        Requirement::updated(function (Requirement $r) {
            if (! $r->wasChanged('status')
                || ! in_array($r->status, [Requirement::STATUS_APPROVED, Requirement::STATUS_REJECTED], true)) {
                return;
            }

            $r->loadMissing('requirementDefinition', 'student');

            $definition = $r->requirementDefinition;
            $url = route($definition?->stage === 'Internship'
                ? 'student.internship.requirements'
                : 'student.field-study.requirements');

            $this->say(
                $r->student,
                $r->status === Requirement::STATUS_APPROVED ? 'requirement.approved' : 'requirement.rejected',
                [
                    'name'   => $definition?->name ?? $r->requirement_name ?? 'A requirement',
                    'reason' => $this->reasonOf($r->remarks),
                ],
                $url
            );
        });

        /* ---------------- Stage status and completions ------------------ */

        Student::updated(function (Student $s) {
            foreach ([
                ['field_study_status', 'Field Study', 'student.field-study.requirements'],
                ['internship_status',  'Internship',  'student.internship.requirements'],
            ] as [$column, $stage, $requirementsRoute]) {
                if (! $s->wasChanged($column)) {
                    continue;
                }

                $key = match ($s->{$column}) {
                    'accepted'                => 'stage.accepted',
                    'requirements_incomplete' => 'stage.incomplete',
                    'rejected'                => 'stage.rejected',
                    default                   => null,
                };

                if ($key) {
                    $this->say(
                        $s,
                        $key,
                        ['stage' => $stage],
                        $key === 'stage.accepted' ? route('student.deployment.select') : route($requirementsRoute)
                    );
                }
            }

            // Completing Field Study sets both columns at once: send one notice.
            if ($s->wasChanged('field_study_completed_at') && $s->field_study_completed_at) {
                $this->say($s, 'completed.fs', [], route('student.field-study'));
            } elseif ($s->wasChanged('field_study_1_completed_at') && $s->field_study_1_completed_at) {
                $this->say($s, 'completed.fs1', [], route('student.field-study'));
            }

            if ($s->wasChanged('internship_completed_at') && $s->internship_completed_at) {
                $this->say($s, 'completed.internship', [], route('student.internship'));
            }

            // The Program Head of the student's program hears about each completed stage.
            foreach ([['field_study_completed_at', 'Field Study'], ['internship_completed_at', 'Internship']] as [$column, $stage]) {
                if ($s->wasChanged($column) && $s->{$column}) {
                    \App\Support\Notices::programHeads((string) $s->program, 'head.student_completed', [
                        'stage'   => $stage,
                        'student' => trim($s->first_name . ' ' . $s->last_name) . " ({$s->student_number})",
                        'program' => $s->program,
                    ], route('program-head.students.show', $s));
                }
            }
        });

        /* ------------------------- Deployment --------------------------- */

        $deployed = function (Deployment $d) {
            $d->loadMissing('student', 'partnerSchool', 'supervisor');

            $this->say($d->student, 'deployment.approved', [
                'school'     => $d->partnerSchool?->school_name ?? 'your partner school',
                'supervisor' => $d->supervisor?->full_name ?? 'assigned',
            ], route($d->program === 'Internship' ? 'student.internship' : 'student.field-study'));
        };

        // Created already approved (manual deployment with a supervisor).
        Deployment::created(function (Deployment $d) use ($deployed) {
            if ($d->supervisor_id && $d->status !== 'cancelled') {
                $deployed($d);
            }
        });

        Deployment::updated(function (Deployment $d) use ($deployed) {
            // Approved: the supervisor is set for the first time.
            if ($d->wasChanged('supervisor_id')
                && $d->getOriginal('supervisor_id') === null
                && $d->supervisor_id !== null
                && $d->status !== 'cancelled') {
                $deployed($d);
            }

           if ($d->wasChanged('status') && $d->status === 'cancelled') {
    $d->loadMissing('student');

    $this->say(
        $d->student,
        'deployment.cancelled',
        ['program' => $d->program],
        route('student.deployment.select')
    );
}
        });

        /* ------------------- Final evaluation released ------------------ */

        Evaluation::updated(function (Evaluation $e) {
            if ($e->wasChanged('coordinator_confirmed_at') && $e->coordinator_confirmed_at && $e->confirmed_at) {
                $e->loadMissing('student');

                $this->say($e->student, 'grades.released', [], route('student.internship'));
            }
        });

        /* ------------------- Supervisor visit / observation ------------- */

        ObservationSchedule::created(function (ObservationSchedule $o) {
            if ($o->status !== ObservationSchedule::STATUS_SCHEDULED) {
                return;
            }

            $o->loadMissing('student');

            $this->say($o->student, 'schedule.set', [
                'date'  => $o->observation_date?->format('M d, Y'),
                'time'  => $o->observation_time ? ' at ' . Carbon::parse($o->observation_time)->format('g:i A') : '',
                'venue' => $o->venue ?: 'your partner school',
            ], route('student.notifications'));
        });

        /* ---------------------------- Attendance ------------------------- */

        DailyLog::created(function (DailyLog $log) {
            if (! $log->recorded_by_head && $log->recorded_by_teacher === null) {
                return;
            }

            $log->loadMissing('student');

            $this->say(
                $log->student,
                $log->status === DailyLog::STATUS_COMPLETED ? 'attendance.recorded' : 'attendance.recorded_pending',
                ['date' => $log->date->format('M d, Y'), 'hours' => number_format((float) $log->hours_rendered, 2)],
                route('student.teaching-hours')
            );
        });

        DailyLog::updated(function (DailyLog $log) {
            if (! $log->wasChanged('status')) {
                return;
            }

            $from = $log->getOriginal('status');
            $to   = $log->status;

            $key = match (true) {
                $from === DailyLog::STATUS_WAITING_HEAD     && $to === DailyLog::STATUS_IN_PROGRESS     => 'attendance.timein_accepted',
                $from === DailyLog::STATUS_WAITING_HEAD     && $to === DailyLog::STATUS_CANCELLED       => 'attendance.timein_cancelled',
                $from === DailyLog::STATUS_WAITING_TIMEOUT  && $to === DailyLog::STATUS_COMPLETED       => 'attendance.timeout_accepted',
                $from === DailyLog::STATUS_AWAITING_TEACHER && $to === DailyLog::STATUS_COMPLETED       => 'attendance.timeout_accepted',
                $from === DailyLog::STATUS_WAITING_TIMEOUT  && $to === DailyLog::STATUS_IN_PROGRESS     => 'attendance.timeout_rejected',
                $from === DailyLog::STATUS_WAITING_TIMEOUT  && $to === DailyLog::STATUS_CANCELLED       => 'attendance.timeout_rejected',
                $from === DailyLog::STATUS_AWAITING_TEACHER && $to === DailyLog::STATUS_WAITING_TIMEOUT => 'attendance.timeout_returned',
                $from === DailyLog::STATUS_IN_PROGRESS      && $to === DailyLog::STATUS_COMPLETED       => 'attendance.paused',
                $to === DailyLog::STATUS_EXPIRED                                                         => 'attendance.expired',
                $from === DailyLog::STATUS_EXPIRED && $to === DailyLog::STATUS_COMPLETED                 => 'attendance.expired_accepted',
                $from === DailyLog::STATUS_EXPIRED && $to === DailyLog::STATUS_CANCELLED                 => 'attendance.expired_rejected',
                default                                                                                  => null,
            };

            if (! $key) {
                return;
            }

            $log->loadMissing('student');

            $this->say($log->student, $key, [
                'date'   => $log->date->format('M d, Y'),
                'hours'  => number_format((float) $log->hours_rendered, 2),
                'reason' => $this->reasonOf($log->cancel_reason),
            ], route('student.teaching-hours'));
        });

        /* ------------------------- Student Head -------------------------- */

        StudentHeadAssignment::created(function (StudentHeadAssignment $a) {
            if ($a->status === StudentHeadAssignment::ACTIVE) {
                $a->loadMissing('student');

                $this->say($a->student, 'head.assigned', [], route('student.head.index'));
            }
        });

        StudentHeadAssignment::updated(function (StudentHeadAssignment $a) {
            if ($a->wasChanged('status') && $a->status === StudentHeadAssignment::ENDED) {
                $a->loadMissing('student');

                $this->say($a->student, 'head.ended', [], route('student.dashboard'));
            }
        });
                /* ------------------------- Activities ---------------------------- */

        ActivityScore::saved(function (ActivityScore $score) {
            if (! $score->wasRecentlyCreated && ! $score->wasChanged('earned_points')) {
                return;
            }

            $score->loadMissing('student', 'activity');

            $this->say($score->student, 'activity.graded', [
                'name'   => $score->activity?->name ?? 'An activity',
                'points' => (int) round((float) $score->earned_points),
                'max'    => (int) round((float) ($score->activity?->max_points ?? 0)),
            ], route('student.activities'));
        });

        ActivitySubmission::updated(function (ActivitySubmission $sub) {
            if (! $sub->wasChanged('status') || $sub->status !== ActivitySubmission::STATUS_REJECTED) {
                return;
            }

            $sub->loadMissing('student', 'activity');

            $this->say($sub->student, 'activity.returned', [
                'name'   => $sub->activity?->name ?? 'An activity',
                'reason' => $this->reasonOf($sub->remarks),
            ], route('student.activities'));
        });

        /* ------------------- Field Study forms and requests -------------- */

        FieldStudySchoolGrade::updated(function (FieldStudySchoolGrade $form) {
            if ($form->wasChanged('confirmed_at') && $form->confirmed_at) {
                $form->loadMissing('student');

                $this->say($form->student, 'fsform.confirmed', [], route('student.field-study'));
            }
        });

      
    }
}
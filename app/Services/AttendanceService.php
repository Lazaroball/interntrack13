<?php

namespace App\Services;

use App\Exceptions\AttendanceException;
use App\Models\Coordinator;
use App\Models\CooperatingTeacher;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\HeadUnavailabilityReport;
use App\Models\Student;
use App\Models\StudentHeadAssignment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * All attendance rules live here. Everything uses Philippines time.
 *
 * A Student Head belongs to a SLOT: partner school + program + block.
 *
 * WHO REVIEWS (see reviewersFor()):
 *   - A Student Head's own attendance -> the Cooperating Teacher (CT) only.
 *   - Any other student               -> the head of the slot (if any) AND the CT.
 *     The CT can always act, even when the head is around. First to act wins.
 *
 * WHO COUNTS THE HOURS:
 *   - Whoever accepts / edits the Time Out (head or CT) completes the entry and
 *     the hours count right away. The CT does NOT confirm what a head accepted.
 *   - The CT sees the head's work in a read-only "Today" roster (present / absent).
 *
 * Flow:
 *   student  timeIn()  -> waiting_head
 *   reviewer acceptTimeIn() / editTimeIn() / cancel()  -> in_progress / cancelled
 *   student  timeOut() -> waiting_timeout
 *   reviewer acceptTimeOut() / editTimeOut()  -> completed (hours counted)
 *   reviewer pause()   -> completed at the pause time
 *
 * LEFTOVERS: rows saved as "awaiting_teacher" before this change are still shown
 * to the CT, who confirms (or returns) them by hand. No new rows get that status.
 *   CT       acceptTimeOut() on awaiting_teacher = confirm -> completed
 *   CT       cancel() on awaiting_teacher = return to the head -> waiting_timeout
 *   system   autoCloseStale() -> 5:00 PM close, waits for the reviewer
 *   system   expireStale()    -> a waiting entry older than 15 days becomes "expired"
 *   coordinator decides an expired entry: accept / edit / reject
 *
 * "Reviewer" is a Student (the head) or a CooperatingTeacher.
 */
class AttendanceService
{
    public const TZ = 'Asia/Manila';

    public const OPEN_TIME   = '06:00:00';
    public const CLOSE_TIME  = '17:00:00';
    public const CLOSE_LABEL = '5:00 PM';

    public const MAX_BACKDATE_DAYS = 7;
    public const MAX_GPS_ACCURACY_M = 150;
    public const DEFAULT_RADIUS_M = 100;

    private const STAGES = ['Field Study', 'Internship'];

    /*
    |--------------------------------------------------------------------------
    | Time helpers
    |--------------------------------------------------------------------------
    */

    public function now(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    public function at(string $date, string $time): Carbon
    {
        return Carbon::parse("{$date} {$time}", self::TZ);
    }

    /** Accepts "H:i" or "H:i:s" and returns "H:i:s". */
    private function parseTime(string $time): string
    {
        $time = trim($time);

        foreach (['H:i', 'H:i:s'] as $format) {
            $parsed = Carbon::createFromFormat($format, $time, self::TZ);

            if ($parsed && $parsed->format($format) === $time) {
                return $parsed->format('H:i:s');
            }
        }

        throw new AttendanceException('Enter a valid time.');
    }

    private function hoursBetween(Carbon $in, Carbon $out): float
    {
        return round(max(0, $out->timestamp - $in->timestamp) / 3600, 2);
    }

    private function earlier(Carbon $a, Carbon $b): Carbon
    {
        return $a->lt($b) ? $a : $b;
    }

    private function cleanReason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if (mb_strlen($reason) < 3) {
            throw new AttendanceException('Please give a short reason.');
        }

        return mb_substr($reason, 0, 255);
    }

    /** When a waiting entry expires: 15 days from now. */
    private function reviewDeadline(): Carbon
    {
        return now()->addDays(DailyLog::REVIEW_WINDOW_DAYS);
    }

    /*
    |--------------------------------------------------------------------------
    | GPS
    |--------------------------------------------------------------------------
    */

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earth = 6371000;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($earth * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    /**
     * @param  array{lat:mixed,lng:mixed,accuracy?:mixed}  $gps
     * @return array{lat:float,lng:float,accuracy:?int}
     */
    private function readGps(array $gps, bool $required): ?array
    {
        $lat = $gps['lat'] ?? null;
        $lng = $gps['lng'] ?? null;

        if ($lat === null || $lat === '' || $lng === null || $lng === '') {
            if ($required) {
                throw new AttendanceException('Location is required. Allow location access and try again.');
            }

            return null;
        }

        if (! is_numeric($lat) || ! is_numeric($lng)
            || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            throw new AttendanceException('The location could not be read. Try again.');
        }

        $accuracy = isset($gps['accuracy']) && is_numeric($gps['accuracy'])
            ? (int) round((float) $gps['accuracy'])
            : null;

        if ($required && $accuracy !== null && $accuracy > self::MAX_GPS_ACCURACY_M) {
            throw new AttendanceException(
                "Your location is not accurate enough ({$accuracy} m). Move to an open area and try again."
            );
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng, 'accuracy' => $accuracy];
    }

    /*
    |--------------------------------------------------------------------------
    | Who reviews whom
    |--------------------------------------------------------------------------
    */

    public function activeAssignment(Student $student): ?StudentHeadAssignment
    {
        return StudentHeadAssignment::active()->where('student_id', $student->id)->first();
    }

    /** The active head of this student's school + program + block. */
    public function headAssignmentFor(Student $student, ?int $schoolId = null): ?StudentHeadAssignment
    {
        $schoolId ??= $student->current_school_id;

        if (! $schoolId || blank($student->program) || blank($student->block)) {
            return null;
        }

        return StudentHeadAssignment::active()
            ->forSlot($schoolId, $student->program, $student->block)
            ->first();
    }

    /**
     * Who may review this student's attendance right now.
     * The CT can ALWAYS act. The head can act on students of his own slot.
     *
     * @return array{head:bool,teacher:bool}
     */
    public function reviewersFor(Student $student): array
    {
        // A Student Head is reviewed by the CT only.
        if ($this->activeAssignment($student)) {
            return ['head' => false, 'teacher' => true];
        }

        return [
            'head'    => (bool) $this->headAssignmentFor($student),
            'teacher' => true,
        ];
    }

    /** The active CT of the school where this student is deployed now. */
    public function teacherFor(Student $student): ?CooperatingTeacher
    {
        $deployment = $this->currentDeployment($student);

        if (! $deployment) {
            return null;
        }

        return CooperatingTeacher::active()
            ->where('partner_school_id', $deployment->partner_school_id)
            ->whereHas('user', fn ($q) => $q->where('status', true))
            ->first();
    }

    /**
     * Why attendance cannot be reviewed for this student. Null when it can.
     * The CT confirms every entry, so the school needs an active CT.
     */
    public function reviewerProblem(Student $student): ?string
    {
        if ($this->teacherFor($student)) {
            return null;
        }

        return 'Your school has no active Cooperating Teacher yet, so nobody can confirm your attendance. Please tell your coordinator.';
    }

    /** May this Student Head review this student's attendance? */
    public function canReviewStudent(Student $head, Student $student): bool
    {
        $mine = $this->activeAssignment($head);

        if (! $mine || $mine->partner_school_id === null || $head->id === $student->id) {
            return false;
        }

        // Another head is reviewed by the CT, not by a head.
        if ($this->activeAssignment($student)) {
            return false;
        }

        return filled($student->block)
            && $student->program === $mine->program
            && (string) $student->block === (string) $mine->block
            && (int) $student->current_school_id === (int) $mine->partner_school_id;
    }

    /** May this CT review this entry? Any entry made at the CT's school. */
    public function canTeacherReviewLog(CooperatingTeacher $teacher, DailyLog $log): bool
    {
        $log->loadMissing('student');

        return $log->student !== null && $teacher->servesLog($log);
    }

    /** @param Student|CooperatingTeacher $reviewer */
    public function canReview($reviewer, DailyLog $log): bool
    {
        if ($reviewer instanceof CooperatingTeacher) {
            return $this->canTeacherReviewLog($reviewer, $log);
        }

        $log->loadMissing('student');

        return $log->student !== null && $this->canReviewStudent($reviewer, $log->student);
    }

    /** Ids of the students this head reviews: same school + program + block, without heads. */
    public function reviewableStudentIds(Student $head): Collection
    {
        $mine = $this->activeAssignment($head);

        if (! $mine || $mine->partner_school_id === null) {
            return collect();
        }

        $headIds = StudentHeadAssignment::active()->pluck('student_id');

        return Student::where('program', $mine->program)
            ->where('block', $mine->block)
            ->where('id', '!=', $head->id)
            ->whereNotIn('id', $headIds)
            ->whereHas('deployments', fn ($d) => $d
                ->deployed()
                ->whereNull('completed_at')
                ->where('partner_school_id', $mine->partner_school_id))
            ->pluck('id');
    }

    /** Every student currently deployed at the CT's school (heads included). */
    public function teacherReviewableStudents(CooperatingTeacher $teacher): Collection
    {
        StudentHeadAssignment::reconcile();

        return $teacher->studentsQuery()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    /**
     * The work list (head or CT).
     *
     * Head: waiting_in, waiting_out, running, sent (old leftovers still with the CT, read-only).
     * CT:   waiting_in, waiting_out, running, awaiting (old leftovers to confirm by hand).
     *
     * @param  Student|CooperatingTeacher  $reviewer
     * @return array<string,Collection>
     */
    public function queueFor($reviewer): array
    {
        StudentHeadAssignment::reconcile();   // a head who moved school is ended first
        $this->autoCloseStale();
        $this->expireStale();

        if ($reviewer instanceof CooperatingTeacher) {
            return $this->teacherQueue($reviewer);
        }

        $ids = $this->reviewableStudentIds($reviewer);

        $base = fn (string $status) => DailyLog::with(['student', 'deployment.partnerSchool', 'timeOutReviewer'])
            ->whereIn('student_id', $ids)
            ->where('status', $status);

        return [
            'waiting_in'  => $base(DailyLog::STATUS_WAITING_HEAD)->orderBy('date')->orderBy('time_in')->get(),
            'waiting_out' => $base(DailyLog::STATUS_WAITING_TIMEOUT)->orderBy('date')->orderBy('time_out')->get(),
            'running'     => $base(DailyLog::STATUS_IN_PROGRESS)->whereDate('date', $this->now()->toDateString())
                                ->orderBy('time_in')->get(),
            'sent'        => $base(DailyLog::STATUS_AWAITING_TEACHER)->orderBy('date')->orderBy('time_out')->get(),
        ];
    }

    private function teacherQueue(CooperatingTeacher $teacher): array
    {
        $base = fn (string $status) => $teacher->logsQuery()
            ->with(['student', 'deployment.partnerSchool', 'timeOutReviewer'])
            ->where('status', $status);

        return [
            'waiting_in'  => $base(DailyLog::STATUS_WAITING_HEAD)->orderBy('date')->orderBy('time_in')->get(),
            'awaiting'    => $base(DailyLog::STATUS_AWAITING_TEACHER)->orderBy('date')->orderBy('time_out')->get(),
            'waiting_out' => $base(DailyLog::STATUS_WAITING_TIMEOUT)->orderBy('date')->orderBy('time_out')->get(),
            'running'     => $base(DailyLog::STATUS_IN_PROGRESS)
                                ->whereDate('date', $this->now()->toDateString())
                                ->orderBy('time_in')->get(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | CT: today's roster (read only)
    |--------------------------------------------------------------------------
    | Every student deployed at the CT's school, grouped by program, for TODAY:
    |   present = today's Time In was accepted (by a head or the CT),
    |   pending = today's Time In is still waiting for review,
    |   absent  = nothing accepted today.
    */

    /**
     * @return array{date:Carbon,programs:Collection,totals:array{students:int,present:int,pending:int,absent:int}}
     *   programs: program => [rows => Collection<array>, students, present, pending, absent]
     *   row: student, status (present|pending|absent), log (first accepted entry, else the latest),
     *        sessions (accepted entries today), last_out (the day's last Time Out, null while timed in),
     *        accepted_by, accepted_role (Student Head|Cooperating Teacher|null), is_head
     */
    public function teacherTodayRoster(CooperatingTeacher $teacher): array
    {
        $today    = $this->now()->toDateString();
        $students = $this->teacherReviewableStudents($teacher);
        $headIds  = StudentHeadAssignment::active()->pluck('student_id')->flip();

        $logs = $teacher->logsQuery()
            ->with(['timeInReviewer', 'timeInTeacher', 'recorder', 'recorderTeacher'])
            ->whereIn('student_id', $students->pluck('id'))
            ->whereDate('date', $today)
            ->whereNotIn('status', [DailyLog::STATUS_CANCELLED, DailyLog::STATUS_EXPIRED])
            ->orderBy('time_in')
            ->get()
            ->groupBy('student_id');

        $accepted = [
            DailyLog::STATUS_IN_PROGRESS,
            DailyLog::STATUS_WAITING_TIMEOUT,
            DailyLog::STATUS_AWAITING_TEACHER,
            DailyLog::STATUS_COMPLETED,
        ];

        $rows = $students->map(function (Student $student) use ($logs, $accepted, $headIds) {
            $mine  = $logs->get($student->id, collect());
            $ok    = $mine->filter(fn (DailyLog $l) => in_array($l->status, $accepted, true));
            $first = $ok->first();

            $status = $first ? 'present' : ($mine->isNotEmpty() ? 'pending' : 'absent');
            $log    = $first ?? $mine->last();

            $byHead = $first && ($first->time_in_reviewed_by !== null || $first->recorded_by_head);

            return [
                'student'       => $student,
                'is_head'       => $headIds->has($student->id),
                'status'        => $status,
                'log'           => $log,
                'sessions'      => $ok->count(),
                'last_out'      => $ok->last()?->status === DailyLog::STATUS_IN_PROGRESS ? null : $ok->last()?->time_out,
                'accepted_by'   => $first ? ($first->time_in_reviewer_name ?? $first->recorded_by_name) : null,
                'accepted_role' => $first ? ($byHead ? 'Student Head' : 'Cooperating Teacher') : null,
            ];
        });

        $count = fn (Collection $r, string $s) => $r->where('status', $s)->count();

        $programs = $rows
            ->groupBy(fn ($r) => $r['student']->program ?: 'No program')
            ->sortKeys()
            ->map(fn (Collection $r) => [
                'rows'     => $r->sortBy(fn ($x) => [
                                  ['present' => 0, 'pending' => 1, 'absent' => 2][$x['status']],
                                  (string) $x['student']->block,
                                  $x['student']->last_name,
                              ])->values(),
                'students' => $r->count(),
                'present'  => $count($r, 'present'),
                'pending'  => $count($r, 'pending'),
                'absent'   => $count($r, 'absent'),
            ]);

        return [
            'date'     => $this->now()->startOfDay(),
            'programs' => $programs,
            'totals'   => [
                'students' => $rows->count(),
                'present'  => $count($rows, 'present'),
                'pending'  => $count($rows, 'pending'),
                'absent'   => $count($rows, 'absent'),
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Deployment
    |--------------------------------------------------------------------------
    */

    public function currentDeployment(Student $student): ?Deployment
    {
        return Deployment::with('partnerSchool')
            ->where('student_id', $student->id)
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled')
            ->orderByRaw('supervisor_id is null')
            ->latest('id')
            ->first();
    }

    private function approvedDeployment(Student $student): Deployment
    {
        $deployment = $this->currentDeployment($student);

        if (! $deployment || ! $deployment->is_approved) {
            throw new AttendanceException('You need an approved deployment before you can log hours.');
        }

        return $deployment;
    }

    private function assertDeploymentDay(Deployment $deployment, Carbon $date): void
    {
        $days = $deployment->assigned_days ?? null;

        if ($days === null || $days === '') {
            return;
        }

        $days = collect(is_iterable($days) ? $days : [$days])
            ->map(fn ($d) => strtolower((string) $d))
            ->filter()
            ->values();

        if ($days->isNotEmpty() && ! $days->contains(strtolower($date->englishDayOfWeek))) {
            throw new AttendanceException('Today is not one of your assigned deployment days.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Student: Time In
    |--------------------------------------------------------------------------
    */

    /** @param array{lat:mixed,lng:mixed,accuracy?:mixed} $gps */
    public function timeIn(Student $student, array $gps): DailyLog
    {
        StudentHeadAssignment::reconcile();   // a head who moved school is ended first
        $this->autoCloseStale();
        $this->expireStale();

        $now   = $this->now();
        $today = $now->toDateString();

        if ($now->lt($this->at($today, self::OPEN_TIME)) || $now->gte($this->at($today, self::CLOSE_TIME))) {
            throw new AttendanceException('Time In is only open from 6:00 AM to ' . self::CLOSE_LABEL . ' (Philippines time).');
        }

        $deployment = $this->approvedDeployment($student);

        $this->assertDeploymentDay($deployment, $now);

        if ($problem = $this->reviewerProblem($student)) {
            throw new AttendanceException($problem);
        }

        $open = DailyLog::where('student_id', $student->id)
            ->whereDate('date', $today)
            ->openSession()
            ->first();

        if ($open) {
            throw new AttendanceException(match ($open->status) {
                DailyLog::STATUS_WAITING_HEAD    => 'Your Time In is still waiting to be approved.',
                DailyLog::STATUS_WAITING_TIMEOUT => 'Your Time Out is waiting to be approved. You can Time In again after it is accepted.',
                default                          => 'You are already timed in.',
            });
        }

        $school = $deployment->partnerSchool;

        if (! $school || $school->latitude === null || $school->longitude === null) {
            throw new AttendanceException('Your partner school has no saved location yet. Please tell your coordinator.');
        }

        $point  = $this->readGps($gps, true);
        $radius = (int) ($school->radius_meters ?: self::DEFAULT_RADIUS_M);

        $distance = self::distanceMeters(
            $point['lat'], $point['lng'],
            (float) $school->latitude, (float) $school->longitude
        );

        if ($distance > $radius) {
            throw new AttendanceException(
                "You are {$distance} m from {$school->school_name}. You must be within {$radius} m to Time In."
            );
        }

        $time = $now->format('H:i:s');

        return DailyLog::create([
            'student_id'         => $student->id,
            'deployment_id'      => $deployment->id,
            'date'               => $today,
            'time_in'            => $time,
            'requested_time_in'  => $time,
            'status'             => DailyLog::STATUS_WAITING_HEAD,
            'time_in_lat'        => $point['lat'],
            'time_in_lng'        => $point['lng'],
            'time_in_accuracy_m' => $point['accuracy'],
            'time_in_distance_m' => $distance,
            'review_expires_at'  => $this->reviewDeadline(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Student: Time Out (allowed outside the radius; the distance is shown to the reviewer)
    |--------------------------------------------------------------------------
    */

    /** @param array{lat?:mixed,lng?:mixed,accuracy?:mixed} $gps */
    public function timeOut(Student $student, array $gps = []): DailyLog
    {
        $this->autoCloseStale();
        $this->expireStale();

        $now = $this->now();

        $log = DailyLog::where('student_id', $student->id)
            ->where('status', DailyLog::STATUS_IN_PROGRESS)
            ->whereDate('date', $now->toDateString())
            ->latest('id')
            ->first();

        if (! $log) {
            throw new AttendanceException('You have no accepted Time In to close. Your Time In must be accepted first.');
        }

        $limit = $this->at($log->date->toDateString(), self::CLOSE_TIME);
        $out   = $this->earlier($now, $limit);

        if ($out->lte($log->startsAt())) {
            throw new AttendanceException('Time Out must be later than your Time In.');
        }

        $point    = $this->readGps($gps, false);
        $distance = null;

        if ($point) {
            $school = optional($log->deployment)->partnerSchool;

            if ($school && $school->latitude !== null && $school->longitude !== null) {
                $distance = self::distanceMeters(
                    $point['lat'], $point['lng'],
                    (float) $school->latitude, (float) $school->longitude
                );
            }
        }

        $time = $out->format('H:i:s');

        $log->update([
            'time_out'            => $time,
            'requested_time_out'  => $time,
            'status'              => DailyLog::STATUS_WAITING_TIMEOUT,
            'auto_closed'         => false,
            'time_out_lat'        => $point['lat'] ?? null,
            'time_out_lng'        => $point['lng'] ?? null,
            'time_out_accuracy_m' => $point['accuracy'] ?? null,
            'time_out_distance_m' => $distance,
            'review_expires_at'   => $this->reviewDeadline(),
            'reminder_sent_at'    => null,
        ]);

        return $log->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewer columns (a head writes *_by, a CT writes *_by_teacher)
    |--------------------------------------------------------------------------
    */

    /** $base: time_in_reviewed | time_out_reviewed | paused | cancelled | recorded */
    private function who($reviewer, string $base): array
    {
        return $reviewer instanceof CooperatingTeacher
            ? [$base . '_by_teacher' => $reviewer->id]
            : [$base . '_by' => $reviewer->id];
    }

    private function stampIn($reviewer): array
    {
        return $this->who($reviewer, 'time_in_reviewed') + ['time_in_reviewed_at' => now()];
    }

    private function stampOut($reviewer): array
    {
        return $this->who($reviewer, 'time_out_reviewed') + ['time_out_reviewed_at' => now()];
    }

    /**
     * Stamp for a Time Out decision. When the CT confirms an entry the head already
     * collected, only the CT id is added so the head's name and time are kept.
     */
    private function stampOutFor(DailyLog $log, $reviewer): array
    {
        if ($reviewer instanceof CooperatingTeacher && $log->status === DailyLog::STATUS_AWAITING_TEACHER) {
            return ['time_out_reviewed_by_teacher' => $reviewer->id];
        }

        return $this->stampOut($reviewer);
    }

    private function roleLabel($reviewer): string
    {
        return $reviewer instanceof CooperatingTeacher ? 'Cooperating Teacher' : 'Student Head';
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewer: review Time In
    |--------------------------------------------------------------------------
    */

    /** @param Student|CooperatingTeacher $reviewer */
    public function acceptTimeIn(DailyLog $log, $reviewer): DailyLog
    {
        return $this->locked($log, $reviewer, function (DailyLog $log) use ($reviewer) {
            $this->requireStatus($log, DailyLog::STATUS_WAITING_HEAD, 'This Time In is no longer waiting.');

            $log->update([
                'status'            => DailyLog::STATUS_IN_PROGRESS,
                'review_expires_at' => null,
                'reminder_sent_at'  => null,
            ] + $this->stampIn($reviewer));

            return $log;
        });
    }

    /** The student tapped early but was not there yet: the reviewer sets the exact arrival time. */
    public function editTimeIn(DailyLog $log, $reviewer, string $time, string $reason): DailyLog
    {
        $reason = $this->cleanReason($reason);
        $time   = $this->parseTime($time);

        return $this->locked($log, $reviewer, function (DailyLog $log) use ($reviewer, $time, $reason) {
            $this->requireStatus($log, DailyLog::STATUS_WAITING_HEAD, 'This Time In is no longer waiting.');

            $date  = $log->date->toDateString();
            $new   = $this->at($date, $time);
            $tap   = $this->at($date, $log->requested_time_in ?: $log->time_in);
            $upper = $this->earlier($this->now(), $this->at($date, self::CLOSE_TIME));

            if ($new->lt($this->at($date, self::OPEN_TIME))) {
                throw new AttendanceException('Time In cannot be earlier than 6:00 AM.');
            }

            if ($new->lt($tap)) {
                throw new AttendanceException('The exact arrival time cannot be earlier than when the student tapped Time In.');
            }

            if ($new->gt($upper)) {
                throw new AttendanceException('The arrival time cannot be in the future or after ' . self::CLOSE_LABEL . '.');
            }

            $log->update([
                'time_in'           => $new->format('H:i:s'),
                'edit_reason'       => $this->appendReason($log->edit_reason, "Time In: {$reason}"),
                'status'            => DailyLog::STATUS_IN_PROGRESS,
                'review_expires_at' => null,
                'reminder_sent_at'  => null,
            ] + $this->stampIn($reviewer));

            return $log;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewer: review Time Out
    |--------------------------------------------------------------------------
    | Head or CT: accepting / editing completes it and counts the hours.
    | The CT can also confirm an old leftover entry (awaiting_teacher).
    */

    public function acceptTimeOut(DailyLog $log, $reviewer): DailyLog
    {
        return $this->locked($log, $reviewer, function (DailyLog $log) use ($reviewer) {
            $this->requireStatusIn(
                $log,
                $this->timeOutStatusesFor($reviewer),
                'This Time Out is no longer waiting.'
            );

            return $this->finish($reviewer, $log, $this->stampOutFor($log, $reviewer));
        });
    }

    public function editTimeOut(DailyLog $log, $reviewer, string $time, string $reason): DailyLog
    {
        $reason = $this->cleanReason($reason);
        $time   = $this->parseTime($time);

        return $this->locked($log, $reviewer, function (DailyLog $log) use ($reviewer, $time, $reason) {
            $this->requireStatusIn(
                $log,
                $this->timeOutStatusesFor($reviewer),
                'This Time Out is no longer waiting.'
            );

            $date  = $log->date->toDateString();
            $new   = $this->at($date, $time);
            $upper = $this->earlier($this->now(), $this->at($date, self::CLOSE_TIME));

            if ($new->lte($log->startsAt())) {
                throw new AttendanceException('Time Out must be later than the Time In.');
            }

            if ($new->gt($upper)) {
                throw new AttendanceException('Time Out cannot be in the future or after ' . self::CLOSE_LABEL . '.');
            }

            $attributes = $this->stampOutFor($log, $reviewer);

            $log->time_out    = $new->format('H:i:s');
            $log->edit_reason = $this->appendReason($log->edit_reason, "Time Out: {$reason}");

            return $this->finish($reviewer, $log, $attributes);
        });
    }

    /** Statuses a reviewer may decide a Time Out on. The CT can also confirm old leftovers. */
    private function timeOutStatusesFor($reviewer): array
    {
        return $reviewer instanceof CooperatingTeacher
            ? [DailyLog::STATUS_WAITING_TIMEOUT, DailyLog::STATUS_AWAITING_TEACHER]
            : [DailyLog::STATUS_WAITING_TIMEOUT];
    }

    /** Head or CT: completes the entry and counts the hours. */
    private function finish($reviewer, DailyLog $log, array $attributes): DailyLog
    {
        return $this->complete($log, $attributes);
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewer: cancel
    |--------------------------------------------------------------------------
    | - A waiting Time In is cancelled: the student was not there.
    | - A waiting Time Out is rejected: the session goes back to "in progress"
    |   and the student can Time Out again. If that day is already over the
    |   student can no longer Time Out, so the session is cancelled instead.
    | - An old leftover entry (awaiting_teacher) can be RETURNED by the CT:
    |   it goes back to "waiting_timeout" for the head (or the CT) to review again.
    */

    public function cancel(DailyLog $log, $reviewer, string $reason): DailyLog
    {
        $reason = $this->cleanReason($reason);

        return $this->locked($log, $reviewer, function (DailyLog $log) use ($reviewer, $reason) {
            if ($log->status === DailyLog::STATUS_WAITING_HEAD) {
                $log->update([
                    'status'            => DailyLog::STATUS_CANCELLED,
                    'cancelled_at'      => now(),
                    'cancel_reason'     => $reason,
                    'review_expires_at' => null,
                    'reminder_sent_at'  => null,
                ] + $this->who($reviewer, 'cancelled'));

                return $log;
            }

            if ($log->status === DailyLog::STATUS_AWAITING_TEACHER) {
                if (! $reviewer instanceof CooperatingTeacher) {
                    throw new AttendanceException('This entry is already with the Cooperating Teacher.');
                }

                $log->update([
                    'status'            => DailyLog::STATUS_WAITING_TIMEOUT,
                    'hours_rendered'    => 0,
                    'cancel_reason'     => mb_substr("Returned by Cooperating Teacher: {$reason}", 0, 255),
                    'review_expires_at' => $this->reviewDeadline(),
                    'reminder_sent_at'  => null,
                ]);

                return $log;
            }

            if ($log->status === DailyLog::STATUS_WAITING_TIMEOUT) {
                if ($log->date->toDateString() < $this->now()->toDateString()) {
                    $log->update([
                        'status'            => DailyLog::STATUS_CANCELLED,
                        'cancelled_at'      => now(),
                        'cancel_reason'     => mb_substr("Time Out rejected: {$reason}", 0, 255),
                        'review_expires_at' => null,
                        'reminder_sent_at'  => null,
                    ] + $this->who($reviewer, 'cancelled'));

                    return $log;
                }

                $log->update([
                    'status'              => DailyLog::STATUS_IN_PROGRESS,
                    'time_out'            => null,
                    'requested_time_out'  => null,
                    'auto_closed'         => false,
                    'time_out_lat'        => null,
                    'time_out_lng'        => null,
                    'time_out_accuracy_m' => null,
                    'time_out_distance_m' => null,
                    'cancel_reason'       => mb_substr("Time Out rejected: {$reason}", 0, 255),
                    'review_expires_at'   => null,
                    'reminder_sent_at'    => null,
                ]);

                return $log;
            }

            throw new AttendanceException('Only waiting requests can be cancelled. Use Pause for a running session.');
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewer: pause a running session
    |--------------------------------------------------------------------------
    | Closes the session at the pause time (now by default, editable). Time up to
    | that moment counts right away (head or CT). The student needs a new Time In.
    */

    public function pause(DailyLog $log, $reviewer, ?string $time, string $reason): DailyLog
    {
        $reason = $this->cleanReason($reason);

        return $this->locked($log, $reviewer, function (DailyLog $log) use ($reviewer, $time, $reason) {
            $this->requireStatus($log, DailyLog::STATUS_IN_PROGRESS, 'Only a running session can be paused.');

            $date  = $log->date->toDateString();
            $upper = $this->earlier($this->now(), $this->at($date, self::CLOSE_TIME));
            $at    = filled($time) ? $this->at($date, $this->parseTime($time)) : $upper;

            if ($at->lte($log->startsAt())) {
                throw new AttendanceException('The pause time must be later than the Time In.');
            }

            if ($at->gt($upper)) {
                throw new AttendanceException('The pause time cannot be in the future or after ' . self::CLOSE_LABEL . '.');
            }

            $log->time_out = $at->format('H:i:s');

            return $this->finish($reviewer, $log, [
                'paused_at'    => $at,
                'pause_reason' => $reason,
            ] + $this->who($reviewer, 'paused') + $this->stampOut($reviewer));
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Reviewer: record for a student (lost phone, live-camera photo)
    |--------------------------------------------------------------------------
    | $data: date (Y-m-d), time_in, time_out, reason, photo (data URL), lat, lng, accuracy
    |
    | Student Head: the head's GPS is saved but never blocks.
    | Cooperating Teacher: must be inside the school's radius, like a Time In.
    | Either way the entry is completed and counted right away.
    */

    /** @param Student|CooperatingTeacher $reviewer */
    public function recordForStudent($reviewer, Student $student, array $data): DailyLog
    {
        $isTeacher = $reviewer instanceof CooperatingTeacher;

        if ($isTeacher) {
            if (! $reviewer->servesStudent($student)) {
                throw new AttendanceException('You can only record attendance for students at your school.');
            }
        } elseif (! $this->canReviewStudent($reviewer, $student)) {
            throw new AttendanceException('You can only record attendance for students you review.');
        }

        $reason = $this->cleanReason($data['reason'] ?? null);

        $now   = $this->now();
        $date  = (string) ($data['date'] ?? '');

        try {
            $day = Carbon::createFromFormat('Y-m-d', $date, self::TZ)->startOfDay();
        } catch (\Throwable) {
            throw new AttendanceException('Choose a valid date.');
        }

        if ($day->gt($now->copy()->startOfDay())) {
            throw new AttendanceException('The date cannot be in the future.');
        }

        if ($day->lt($now->copy()->startOfDay()->subDays(self::MAX_BACKDATE_DAYS))) {
            throw new AttendanceException('You can only record up to ' . self::MAX_BACKDATE_DAYS . ' days back.');
        }

        $in  = $this->parseTime((string) ($data['time_in'] ?? ''));
        $out = $this->parseTime((string) ($data['time_out'] ?? ''));

        $inAt  = $this->at($date, $in);
        $outAt = $this->at($date, $out);
        $upper = $this->earlier($now, $this->at($date, self::CLOSE_TIME));

        if ($inAt->lt($this->at($date, self::OPEN_TIME))) {
            throw new AttendanceException('Time In cannot be earlier than 6:00 AM.');
        }

        if ($outAt->lte($inAt)) {
            throw new AttendanceException('Time Out must be later than Time In.');
        }

        if ($outAt->gt($upper)) {
            throw new AttendanceException('Time Out cannot be in the future or after ' . self::CLOSE_LABEL . '.');
        }

        $deployment = $this->approvedDeployment($student);

        $start = $deployment->start_date ?? $deployment->deployment_date;

        if ($start && $day->lt($start->copy()->startOfDay())) {
            throw new AttendanceException('That date is before the student\'s deployment started.');
        }

        $this->assertDeploymentDay($deployment, $day);

        $clash = DailyLog::where('student_id', $student->id)
            ->whereDate('date', $date)
            ->whereNotIn('status', [DailyLog::STATUS_CANCELLED, DailyLog::STATUS_EXPIRED])
            ->get()
            ->contains(fn (DailyLog $l) => $l->time_in < $out && ($l->time_out ?? '23:59:59') > $in);

        if ($clash) {
            throw new AttendanceException('This student already has attendance that overlaps those times.');
        }

        if ($isTeacher) {
            if ((int) $deployment->partner_school_id !== (int) $reviewer->partner_school_id) {
                throw new AttendanceException('This student is not deployed at your school.');
            }

            $school = $deployment->partnerSchool;

            if (! $school || $school->latitude === null || $school->longitude === null) {
                throw new AttendanceException('Your school has no saved location yet. Please tell the coordinator.');
            }

            $point  = $this->readGps([
                'lat'      => $data['lat'] ?? null,
                'lng'      => $data['lng'] ?? null,
                'accuracy' => $data['accuracy'] ?? null,
            ], true);

            $radius   = (int) ($school->radius_meters ?: self::DEFAULT_RADIUS_M);
            $distance = self::distanceMeters(
                $point['lat'], $point['lng'],
                (float) $school->latitude, (float) $school->longitude
            );

            if ($distance > $radius) {
                throw new AttendanceException(
                    "You are {$distance} m from {$school->school_name}. You must be within {$radius} m to record attendance."
                );
            }
        } else {
            $point = $this->readGps(['lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null], false);
        }

        $path = $this->storePhoto((string) ($data['photo'] ?? ''), $student, $reviewer, $now);

        return DB::transaction(function () use (
            $reviewer, $isTeacher, $student, $deployment, $date, $in, $out, $inAt, $outAt, $reason, $path, $point
        ) {
            $log = DailyLog::create([
                'student_id'        => $student->id,
                'deployment_id'     => $deployment->id,
                'date'              => $date,
                'time_in'           => $in,
                'time_out'          => $out,
                'hours_rendered'    => $this->hoursBetween($inAt, $outAt),
                'status'            => DailyLog::STATUS_COMPLETED,
                'review_expires_at' => null,
                'edit_reason'       => mb_substr("Recorded by {$this->roleLabel($reviewer)}: {$reason}", 0, 255),
                'recorded_by_head'  => ! $isTeacher,
                'photo_path'        => $path,
                'recorded_lat'      => $point['lat'] ?? null,
                'recorded_lng'      => $point['lng'] ?? null,
            ] + $this->stampIn($reviewer) + $this->stampOut($reviewer) + $this->who($reviewer, 'recorded'));

            $this->syncStudentHours($student, $deployment->program);

            return $log;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | 5:00 PM automatic close (and stale sessions from earlier days)
    |--------------------------------------------------------------------------
    | A running session is closed at 5:00 PM and waits for the reviewer.
    | No hours are counted until it is accepted. The 15-day window starts here.
    */

    public function autoCloseStale(): int
    {
        $now   = $this->now();
        $today = $now->toDateString();

        $query = DailyLog::where('status', DailyLog::STATUS_IN_PROGRESS)
            ->where(function ($q) use ($now, $today) {
                $q->whereDate('date', '<', $today);

                if ($now->gte($this->at($today, self::CLOSE_TIME))) {
                    $q->orWhereDate('date', $today);
                }
            });

        $closed = 0;

        $query->chunkById(100, function ($logs) use (&$closed) {
            foreach ($logs as $log) {
                $close = $log->time_in && $log->time_in >= self::CLOSE_TIME ? $log->time_in : self::CLOSE_TIME;

                $log->update([
                    'time_out'           => $close,
                    'requested_time_out' => $close,
                    'status'             => DailyLog::STATUS_WAITING_TIMEOUT,
                    'auto_closed'        => true,
                    'review_expires_at'  => $this->reviewDeadline(),
                    'reminder_sent_at'   => null,
                ]);

                $closed++;
            }
        });

        return $closed;
    }

    /*
    |--------------------------------------------------------------------------
    | 15-day expiry (escalates to the coordinator)
    |--------------------------------------------------------------------------
    */

    /** Waiting entries past their 15 days become "expired". They count nothing until the coordinator decides. */
    public function expireStale(): int
    {
        $count = 0;

        DailyLog::dueForExpiry()->chunkById(100, function ($logs) use (&$count) {
            foreach ($logs as $log) {
                $log->update([
                    'expired_from' => $log->status,
                    'status'       => DailyLog::STATUS_EXPIRED,
                    'expired_at'   => now(),
                ]);

                $count++;
            }
        });

        return $count;
    }

    /**
     * Marks entries that reached day 10 so the CT panel can show the reminder.
     * (There is no notification layer yet; the panel reads reminder_sent_at.)
     */
    public function sendDueReminders(): int
    {
        return DailyLog::dueForReminder()->update(['reminder_sent_at' => now()]);
    }

    /*
    |--------------------------------------------------------------------------
    | Coordinator: decide an expired entry
    |--------------------------------------------------------------------------
    */

    /** Expired entries still waiting for the coordinator, oldest first. */
    public function expiredQueue(): Collection
    {
        return DailyLog::with(['student', 'deployment.partnerSchool'])
            ->expiredPending()
            ->orderBy('expired_at')
            ->get();
    }

    /** Accept as is. Only possible when the student already sent a Time Out. */
    public function coordinatorAccept(DailyLog $log, Coordinator $coordinator): DailyLog
    {
        return $this->lockedExpired($log, function (DailyLog $log) use ($coordinator) {
            $hadTimeOut = in_array($log->expired_from, [
                DailyLog::STATUS_WAITING_TIMEOUT,
                DailyLog::STATUS_AWAITING_TEACHER,
            ], true);

            if (! $hadTimeOut || ! $log->time_out) {
                throw new AttendanceException('This entry has no Time Out yet. Enter both times, or reject it.');
            }

            $log->edit_reason = $this->appendReason($log->edit_reason, 'Accepted by coordinator after expiry');

            return $this->complete($log, $this->decision($coordinator, DailyLog::DECISION_ACCEPTED));
        });
    }

    /** Set both times with a reason, then count the entry. */
    public function coordinatorEdit(DailyLog $log, Coordinator $coordinator, string $timeIn, string $timeOut, string $reason): DailyLog
    {
        $reason  = $this->cleanReason($reason);
        $timeIn  = $this->parseTime($timeIn);
        $timeOut = $this->parseTime($timeOut);

        return $this->lockedExpired($log, function (DailyLog $log) use ($coordinator, $timeIn, $timeOut, $reason) {
            $date  = $log->date->toDateString();
            $inAt  = $this->at($date, $timeIn);
            $outAt = $this->at($date, $timeOut);
            $upper = $this->earlier($this->now(), $this->at($date, self::CLOSE_TIME));

            if ($inAt->lt($this->at($date, self::OPEN_TIME))) {
                throw new AttendanceException('Time In cannot be earlier than 6:00 AM.');
            }

            if ($outAt->lte($inAt)) {
                throw new AttendanceException('Time Out must be later than Time In.');
            }

            if ($outAt->gt($upper)) {
                throw new AttendanceException('Time Out cannot be in the future or after ' . self::CLOSE_LABEL . '.');
            }

            $clash = DailyLog::where('student_id', $log->student_id)
                ->whereDate('date', $date)
                ->where('id', '!=', $log->id)
                ->whereNotIn('status', [DailyLog::STATUS_CANCELLED, DailyLog::STATUS_EXPIRED])
                ->get()
                ->contains(fn (DailyLog $l) => $l->time_in < $timeOut && ($l->time_out ?? '23:59:59') > $timeIn);

            if ($clash) {
                throw new AttendanceException('This student already has attendance that overlaps those times.');
            }

            $log->time_in     = $timeIn;
            $log->time_out    = $timeOut;
            $log->edit_reason = $this->appendReason($log->edit_reason, "Coordinator edited after expiry: {$reason}");

            return $this->complete($log, $this->decision($coordinator, DailyLog::DECISION_EDITED));
        });
    }

    public function coordinatorReject(DailyLog $log, Coordinator $coordinator, string $reason): DailyLog
    {
        $reason = $this->cleanReason($reason);

        return $this->lockedExpired($log, function (DailyLog $log) use ($coordinator, $reason) {
            $log->update([
                'status'        => DailyLog::STATUS_CANCELLED,
                'cancelled_at'  => now(),
                'cancel_reason' => mb_substr("Rejected by coordinator after expiry: {$reason}", 0, 255),
            ] + $this->decision($coordinator, DailyLog::DECISION_REJECTED));

            return $log;
        });
    }

    private function decision(Coordinator $coordinator, string $decision): array
    {
        return [
            'expired_decision'   => $decision,
            'expired_decided_by' => $coordinator->id,
            'expired_decided_at' => now(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Hours
    |--------------------------------------------------------------------------
    | students.field_study_hours / internship_hours = exact total in minutesof
    | COMPLETED logs for that program. Old awaiting_teacher leftovers count nothing
    | until the CT confirms them.
    */

       public function syncStudentHours(Student $student, ?string $program): void
    {
        if (! in_array($program, self::STAGES, true)) {
            return;
        }

        $deploymentIds = Deployment::where('student_id', $student->id)
            ->where('program', $program)
            ->pluck('id');

        $total = DailyLog::where('student_id', $student->id)
            ->whereIn('deployment_id', $deploymentIds)
            ->where('status', DailyLog::STATUS_COMPLETED)
            ->sum('hours_rendered');

        $column = $program === 'Internship' ? 'internship_hours' : 'field_study_hours';

        // Keep exact minutes (rounded down). 59 min = 0.9833 hr, not 1.
        $minutes = (int) floor(((float) $total) * 60 + 0.0001);

        $student->forceFill([$column => round($minutes / 60, 4)])->save();
    }

    /*
    |--------------------------------------------------------------------------
    | Internals
    |--------------------------------------------------------------------------
    */

    /** Runs a reviewer action inside a transaction on a locked row, after the permission check. */
    private function locked(DailyLog $log, $reviewer, \Closure $action): DailyLog
    {
        return DB::transaction(function () use ($log, $reviewer, $action) {
            $fresh = DailyLog::with(['student', 'deployment'])->lockForUpdate()->findOrFail($log->id);

            if (! $this->canReview($reviewer, $fresh)) {
                throw new AttendanceException('You cannot review this attendance entry.');
            }

            $result = $action($fresh);

            return $result->refresh();
        });
    }

    /** Same, for a coordinator decision on an expired entry. */
    private function lockedExpired(DailyLog $log, \Closure $action): DailyLog
    {
        return DB::transaction(function () use ($log, $action) {
            $fresh = DailyLog::with(['student', 'deployment'])->lockForUpdate()->findOrFail($log->id);

            if ($fresh->status !== DailyLog::STATUS_EXPIRED || $fresh->expired_decision !== null) {
                throw new AttendanceException('This entry is not waiting for a coordinator decision.');
            }

            $result = $action($fresh);

            return $result->refresh();
        });
    }

    private function requireStatus(DailyLog $log, string $status, string $message): void
    {
        if ($log->status !== $status) {
            throw new AttendanceException($message);
        }
    }

    private function requireStatusIn(DailyLog $log, array $statuses, string $message): void
    {
        if (! in_array($log->status, $statuses, true)) {
            throw new AttendanceException($message);
        }
    }

    /**
     * Sets hours, marks the row completed, applies $attributes and updates the student's totals.
     * time_in / time_out must already be set on $log.
     */
    private function complete(DailyLog $log, array $attributes = []): DailyLog
    {
        $in  = $log->startsAt();
        $out = $log->endsAt();

        if (! $in || ! $out || $out->lte($in)) {
            throw new AttendanceException('Time Out must be later than Time In.');
        }

        $log->forceFill($attributes);

        $log->hours_rendered    = $this->hoursBetween($in, $out);
        $log->status            = DailyLog::STATUS_COMPLETED;
        $log->review_expires_at = null;
        $log->reminder_sent_at  = null;
        $log->save();

        $this->syncStudentHours(
            $log->student ?? $log->student()->first(),
            optional($log->deployment)->program ?? optional(Deployment::find($log->deployment_id))->program
        );

        return $log;
    }

    private function appendReason(?string $existing, string $new): string
    {
        $text = $existing ? "{$existing} | {$new}" : $new;

        return mb_substr($text, 0, 255);
    }

    /*
    |--------------------------------------------------------------------------
    | Camera photo (live camera only; the page sends a canvas image)
    |--------------------------------------------------------------------------
    | The photo is decoded, checked, re-encoded as a plain JPEG (this strips
    | anything that is not image data), stamped with the SERVER time and the
    | names, and stored on the private "local" disk.
    */

    /** @param Student|CooperatingTeacher $reviewer */
    private function storePhoto(string $dataUrl, Student $student, $reviewer, Carbon $stamp): string
    {
        if (! preg_match('#^data:image/(jpeg|png);base64,(.+)$#s', $dataUrl, $m)) {
            throw new AttendanceException('A photo taken with the camera is required.');
        }

        $binary = base64_decode($m[2], true);

        if ($binary === false || strlen($binary) > 4 * 1024 * 1024) {
            throw new AttendanceException('The photo is invalid or too large.');
        }

        $info = @getimagesizefromstring($binary);

        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png'], true)
            || $info[0] < 200 || $info[1] < 200) {
            throw new AttendanceException('The photo is invalid or too small. Take it again.');
        }

        $image = @imagecreatefromstring($binary);

        if (! $image) {
            throw new AttendanceException('The photo could not be read. Take it again.');
        }

        if (imagesx($image) > 1280) {
            $image = imagescale($image, 1280);
        }

        $w = imagesx($image);
        $h = imagesy($image);

        $black = imagecolorallocatealpha($image, 0, 0, 0, 40);
        $white = imagecolorallocate($image, 255, 255, 255);

        imagefilledrectangle($image, 0, $h - 44, $w, $h, $black);

        imagestring($image, 4, 8, $h - 40, Str::ascii(
            $student->full_name . ' | ' . $stamp->format('M d, Y g:i A') . ' PHT'
        ), $white);

        imagestring($image, 3, 8, $h - 20, Str::ascii(
            'Recorded by ' . $this->roleLabel($reviewer) . ' ' . $reviewer->full_name . ' | InternTrack'
        ), $white);

        ob_start();
        imagejpeg($image, null, 80);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        $path = 'attendance/' . $student->id . '/' . Str::uuid() . '.jpg';

        Storage::disk('local')->put($path, $jpeg);

        return $path;
    }
}
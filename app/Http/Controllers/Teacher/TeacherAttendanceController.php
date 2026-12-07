<?php

namespace App\Http\Controllers\Teacher;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\CooperatingTeacher;
use App\Models\DailyLog;
use App\Models\Student;
use App\Services\AttendanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Cooperating Teacher attendance pages. Only reachable through the
 * "cooperating.teacher" middleware (active CT account).
 *
 * The CT can act on every student at the school, with or without a Student Head.
 * What a head accepts is final; the CT only sees it in the read-only Today roster.
 * Old leftovers (awaiting_teacher, saved before that change) are confirmed by hand here.
 */
class TeacherAttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance)
    {
    }

    private function teacher(Request $request): CooperatingTeacher
    {
        return $request->attributes->get('teacher');
    }

    public function index(Request $request)
    {
        $teacher = $this->teacher($request);
        $queue   = $this->attendance->queueFor($teacher);

        $waiting = $queue['waiting_in']
            ->concat($queue['waiting_out'])
            ->concat($queue['awaiting']);

        return view('teacher.attendance.index', [
            'teacher'      => $teacher,
            'queue'        => $queue,
            'waiting'      => $waiting,
            'expiringSoon' => $waiting->filter(fn ($l) => $l->reminder_sent_at !== null)->count(),
            'expired'      => $teacher->logsQuery()->expiredPending()->count(),
            'covered'      => $this->attendance->teacherReviewableStudents($teacher)->count(),
            'roster'       => $this->attendance->teacherTodayRoster($teacher),
        ]);
    }

    /* ------------------------------ Review actions ------------------------------ */

    public function accept(Request $request, DailyLog $log)
    {
        $teacher = $this->teacher($request);

        $message = match ($log->status) {
            DailyLog::STATUS_AWAITING_TEACHER => 'Confirmed. The hours are counted.',
            default                           => 'Accepted.',
        };

        return $this->run(function () use ($log, $teacher) {
            match ($log->status) {
                DailyLog::STATUS_WAITING_HEAD     => $this->attendance->acceptTimeIn($log, $teacher),
                DailyLog::STATUS_WAITING_TIMEOUT,
                DailyLog::STATUS_AWAITING_TEACHER => $this->attendance->acceptTimeOut($log, $teacher),
                default => throw new AttendanceException('This entry is no longer waiting.'),
            };
        }, $message);
    }

    public function edit(Request $request, DailyLog $log)
    {
        $data = $request->validate([
            'time'   => ['required', 'string', 'max:8'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $teacher = $this->teacher($request);

        return $this->run(function () use ($log, $teacher, $data) {
            match ($log->status) {
                DailyLog::STATUS_WAITING_HEAD     => $this->attendance->editTimeIn($log, $teacher, $data['time'], $data['reason']),
                DailyLog::STATUS_WAITING_TIMEOUT,
                DailyLog::STATUS_AWAITING_TEACHER => $this->attendance->editTimeOut($log, $teacher, $data['time'], $data['reason']),
                default => throw new AttendanceException('This entry is no longer waiting.'),
            };
        }, 'Time updated and accepted.');
    }

    public function cancel(Request $request, DailyLog $log)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        $teacher = $this->teacher($request);

        $message = match ($log->status) {
            DailyLog::STATUS_AWAITING_TEACHER => 'Returned to the Student Head.',
            DailyLog::STATUS_WAITING_TIMEOUT  => 'Time Out rejected.',
            default                           => 'Request cancelled.',
        };

        return $this->run(
            fn () => $this->attendance->cancel($log, $teacher, $data['reason']),
            $message
        );
    }

    public function pause(Request $request, DailyLog $log)
    {
        $data = $request->validate([
            'time'   => ['nullable', 'string', 'max:8'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $teacher = $this->teacher($request);

        return $this->run(
            fn () => $this->attendance->pause($log, $teacher, $data['time'] ?? null, $data['reason']),
            'Session paused. The student must Time In again for you to accept.'
        );
    }

    /* --------------------------- Record for a student --------------------------- */

    public function recordForm(Request $request)
    {
        $teacher = $this->teacher($request);
        $now     = $this->attendance->now();

        return view('teacher.attendance.record', [
            'teacher'  => $teacher,
            'students' => $this->attendance->teacherReviewableStudents($teacher),
            'today'    => $now->toDateString(),
            'earliest' => $now->copy()->subDays(AttendanceService::MAX_BACKDATE_DAYS)->toDateString(),
        ]);
    }

    public function record(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'date'       => ['required', 'date_format:Y-m-d'],
            'time_in'    => ['required', 'string', 'max:8'],
            'time_out'   => ['required', 'string', 'max:8'],
            'reason'     => ['required', 'string', 'min:3', 'max:255'],
            'photo'      => ['required', 'string'],
            'lat'        => ['required', 'numeric'],
            'lng'        => ['required', 'numeric'],
            'accuracy'   => ['nullable', 'numeric'],
        ], [
            'photo.required' => 'Take the photo with the camera first.',
            'lat.required'   => 'Your location is required. Allow location access and try again.',
            'lng.required'   => 'Your location is required. Allow location access and try again.',
        ]);

        $teacher = $this->teacher($request);
        $student = Student::find($data['student_id']);

        if (! $student) {
            return back()->withInput($request->except('photo'))->with('error', 'Student not found.');
        }

        try {
            $log = $this->attendance->recordForStudent($teacher, $student, $data);
        } catch (AttendanceException $e) {
            return back()->withInput($request->except('photo'))->with('error', $e->getMessage());
        }

        return redirect()
            ->route('teacher.dashboard')
            ->with('success', "Recorded {$log->hours_rendered} hours for {$student->full_name}.");
    }

    /* ----------------------------- Private photo ------------------------------ */

    public function photo(Request $request, DailyLog $log)
    {
        $teacher = $this->teacher($request);

        abort_unless($teacher->servesLog($log), 403);
        abort_unless($log->has_photo && Storage::disk('local')->exists($log->photo_path), 404);

        return Storage::disk('local')->response($log->photo_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    private function run(Closure $action, string $ok)
    {
        try {
            $action();
        } catch (AttendanceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $ok);
    }
}
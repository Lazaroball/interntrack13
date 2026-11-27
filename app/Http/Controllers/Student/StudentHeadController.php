<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Student;
use App\Services\AttendanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Student Head pages. Only reachable through the "student.head" middleware.
 * The head collects the attendance of the block. Accepting a Time Out sends it
 * to the Cooperating Teacher, who confirms it. Hours count after the CT confirms.
 */
class StudentHeadController extends Controller
{
    public function __construct(private AttendanceService $attendance)
    {
    }

    private function head(Request $request): Student
    {
        return $request->attributes->get('head');
    }

    public function index(Request $request)
    {
        $head = $this->head($request);

        return view('student.head.index', [
            'student'    => $head,
            'assignment' => $request->attributes->get('head_assignment'),
            'queue'      => $this->attendance->queueFor($head),
        ]);
    }

    /* ------------------------------ Review actions ------------------------------ */

    public function accept(Request $request, DailyLog $log)
    {
        $head = $this->head($request);

        $message = $log->status === DailyLog::STATUS_WAITING_TIMEOUT
            ? 'Accepted and sent to the Cooperating Teacher to confirm.'
            : 'Accepted.';

        return $this->run(function () use ($log, $head) {
            match ($log->status) {
                DailyLog::STATUS_WAITING_HEAD    => $this->attendance->acceptTimeIn($log, $head),
                DailyLog::STATUS_WAITING_TIMEOUT => $this->attendance->acceptTimeOut($log, $head),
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

        $head = $this->head($request);

        $message = $log->status === DailyLog::STATUS_WAITING_TIMEOUT
            ? 'Time updated and sent to the Cooperating Teacher to confirm.'
            : 'Time updated and accepted.';

        return $this->run(function () use ($log, $head, $data) {
            match ($log->status) {
                DailyLog::STATUS_WAITING_HEAD    => $this->attendance->editTimeIn($log, $head, $data['time'], $data['reason']),
                DailyLog::STATUS_WAITING_TIMEOUT => $this->attendance->editTimeOut($log, $head, $data['time'], $data['reason']),
                default => throw new AttendanceException('This entry is no longer waiting.'),
            };
        }, $message);
    }

    public function cancel(Request $request, DailyLog $log)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        $head = $this->head($request);

        return $this->run(
            fn () => $this->attendance->cancel($log, $head, $data['reason']),
            $log->status === DailyLog::STATUS_WAITING_TIMEOUT ? 'Time Out rejected. The student can Time Out again.' : 'Request cancelled.'
        );
    }

    public function pause(Request $request, DailyLog $log)
    {
        $data = $request->validate([
            'time'   => ['nullable', 'string', 'max:8'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $head = $this->head($request);

        return $this->run(
            fn () => $this->attendance->pause($log, $head, $data['time'] ?? null, $data['reason']),
            'Session paused and sent to the Cooperating Teacher to confirm. The student must Time In again for you to accept.'
        );
    }

    /* --------------------------- Record for a student --------------------------- */

    public function recordForm(Request $request)
    {
        $head = $this->head($request);

        $students = Student::whereIn('id', $this->attendance->reviewableStudentIds($head))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $now = $this->attendance->now();

        return view('student.head.record', [
            'student'  => $head,
            'students' => $students,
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
            'lat'        => ['nullable', 'numeric'],
            'lng'        => ['nullable', 'numeric'],
        ], [
            'photo.required' => 'Take the photo with the camera first.',
        ]);

        $head    = $this->head($request);
        $student = Student::find($data['student_id']);

        if (! $student) {
            return back()->withInput($request->except('photo'))->with('error', 'Student not found.');
        }

        try {
            $log = $this->attendance->recordForStudent($head, $student, $data);
        } catch (AttendanceException $e) {
            return back()->withInput($request->except('photo'))->with('error', $e->getMessage());
        }

        return redirect()
            ->route('student.head.index')
            ->with('success', "Recorded {$log->hours_rendered} hours for {$student->full_name}. Sent to the Cooperating Teacher to confirm.");
    }

    /* ----------------------------- Private photo ------------------------------ */

    public function photo(Request $request, DailyLog $log)
    {
        $head = $this->head($request);

        abort_unless($this->attendance->canReview($head, $log), 403);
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
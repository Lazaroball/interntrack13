<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\HeadUnavailabilityReport;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class DailyLogController extends Controller
{
   

    const STAGES = ['Field Study', 'Internship'];

    public function __construct(private AttendanceService $attendance)
    {
    }

    protected function student()
    {
        return Auth::user()->student;
    }

    /**
     * Field Study and Internship are separate modules.
     * The student's own stage (Student::active_stage) is the only stage they
     * can see or log hours for. A ?stage= value in the URL is ignored.
     */
    protected function stageFor($student): string
    {
        return $student->active_stage;
    }

    /**
     * Null when the student's open deployment matches their stage,
     * otherwise a message explaining the mismatch.
     */
    protected function stageMismatch($student): ?string
    {
        $stage      = $this->stageFor($student);
        $deployment = $this->attendance->currentDeployment($student);

        if ($deployment && $deployment->program !== $stage) {
            return "Your open deployment is for {$deployment->program}, but your account is on {$stage}. "
                . 'Please contact your coordinator.';
        }

        return null;
    }

    /**
     * GET /student/teaching-hours
     */
    public function index(Request $request)
    {
        $student = $this->student();

        abort_unless($student, 403, 'No student profile is linked to this account.');

        $this->attendance->autoCloseStale();
        $this->attendance->expireStale();

        $stage = $this->stageFor($student);

        $openDeployment = $this->attendance->currentDeployment($student);

        // Only this stage's deployments and logs are ever loaded.
        $stageDeployments = Deployment::with(['partnerSchool', 'supervisor'])
            ->where('student_id', $student->id)
            ->where('program', $stage)
            ->latest('id')
            ->get();

        $deploymentIds  = $stageDeployments->pluck('id');
        $deployment     = $stageDeployments->first(fn ($d) => $d->status !== 'cancelled');
        $stageCompleted = (bool) optional($deployment)->completed_at;

        $canLogHours = (bool) (
            $openDeployment
            && $openDeployment->is_approved
            && $openDeployment->program === $stage
        );

        $today = $this->attendance->now()->toDateString();

        $todayLogs = DailyLog::where('student_id', $student->id)
            ->whereIn('deployment_id', $deploymentIds)
            ->whereDate('date', $today)
            ->orderBy('time_in')
            ->get();

        $activeTodayLog = $todayLogs->firstWhere('status', DailyLog::STATUS_IN_PROGRESS);
        $waitingLog     = $todayLogs->first(fn ($l) => $l->needs_approval);

        $todayTotalHours = round((float) $todayLogs->where('status', DailyLog::STATUS_COMPLETED)->sum('hours_rendered'), 2);

        $totalHours = round((float) DailyLog::where('student_id', $student->id)
            ->whereIn('deployment_id', $deploymentIds)
            ->counted()
            ->sum('hours_rendered'), 2);

        $history = DailyLog::where('student_id', $student->id)
            ->whereIn('deployment_id', $deploymentIds)
            ->orderByDesc('date')
            ->orderByDesc('time_in')
            ->paginate(15)
            ->withQueryString();

                $requiredHours   = (int) config('ojt.required_hours.' . ($stage === 'Internship' ? 'internship' : 'field_study'));
        $progressPercent = \App\Models\Student::percent($totalHours, $requiredHours);

        return view('student.teaching-hours.index', [
            'student'          => $student,
            'stage'            => $stage,
            'isInternship'     => $stage === 'Internship',
            'deployment'       => $deployment,
            'program'          => $stage,
            'canLogHours'      => $canLogHours,
            'stageCompleted'   => $stageCompleted,
            'todayLogs'        => $todayLogs,
            'activeTodayLog'   => $activeTodayLog,
            'waitingLog'       => $waitingLog,
            'todayTotalHours'  => $todayTotalHours,
            'totalHours'       => $totalHours,
            'requiredHours' => $requiredHours,
            'progressPercent'  => $progressPercent,
            'history'          => $history,
            'reviewerProblem'  => $canLogHours ? $this->attendance->reviewerProblem($student) : null,
            'reportProblem'    => HeadUnavailabilityReport::problemFor($student),
            'reasons'          => HeadUnavailabilityReport::REASONS,
            'isHead'           => $student->is_student_head,
        ]);
    }

    public function timeIn(Request $request)
    {
        $student = $this->student();

        abort_unless($student, 403);

        if ($problem = $this->stageMismatch($student)) {
            return back()->with('error', $problem);
        }

        $data = $request->validate([
            'lat'      => ['nullable', 'numeric'],
            'lng'      => ['nullable', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
        ]);

        try {
            $this->attendance->timeIn($student, $data);
        } catch (AttendanceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Time In sent. It will be reviewed by your Student Head or Cooperating Teacher.');
    }

    public function timeOut(Request $request)
    {
        $student = $this->student();

        abort_unless($student, 403);

        if ($problem = $this->stageMismatch($student)) {
            return back()->with('error', $problem);
        }

        $data = $request->validate([
            'lat'      => ['nullable', 'numeric'],
            'lng'      => ['nullable', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
        ]);

        try {
            $this->attendance->timeOut($student, $data);
        } catch (AttendanceException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Time Out sent. It will be reviewed. Hours count after it is accepted.');
    }

    /**
     * "My Student Head is unavailable" report. Not a chat: a fixed reason and a short note.
     */
    public function report(Request $request)
    {
        $student = $this->student();

        abort_unless($student, 403);

        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(HeadUnavailabilityReport::REASONS))],
            'note'   => ['nullable', 'string', 'max:' . HeadUnavailabilityReport::NOTE_MAX],
        ]);

        if ($problem = HeadUnavailabilityReport::problemFor($student)) {
            return back()->with('error', $problem);
        }

        // reporter_type and category are filled in by the model (student "head unavailable" report).
        HeadUnavailabilityReport::create([
            'partner_school_id' => $student->current_school_id,
            'program'     => $student->program,
            'block'       => (string) $student->block,
            'reported_by' => $student->id,
            'reason'      => $data['reason'],
            'note'        => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'status'      => 'open',
        ]);

        return back()->with('success', 'Report sent. Your coordinator will assign a new Student Head.');
    }

    /** GET /student/teaching-hours/dtr?stage= : the student's own Daily Time Record. */
    public function dtr(Request $request)
    {
        $student = $this->student();

        abort_unless($student, 403, 'No student profile is linked to this account.');

        return \App\Services\DtrReport::pdf($student, $request->query('stage'), $request->query('from'), $request->query('to'));
    }
}

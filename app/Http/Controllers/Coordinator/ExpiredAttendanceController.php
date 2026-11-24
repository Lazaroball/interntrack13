<?php

namespace App\Http\Controllers\Coordinator;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\Coordinator;
use App\Models\DailyLog;
use App\Services\AttendanceService;
use Closure;
use Illuminate\Http\Request;

/**
 * Attendance that waited 15 days for the reviewer and escalated to the coordinator.
 * The coordinator accepts it as is, edits both times, or rejects it.
 */
class ExpiredAttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance)
    {
    }

    private function coordinator(): Coordinator
    {
        $coordinator = auth()->user()->coordinator;

        abort_unless($coordinator, 403, 'No coordinator profile is linked to this account.');

        return $coordinator;
    }

    /** ?tab=pending|decided  &school=ID */
    public function index(Request $request)
    {
        $this->attendance->expireStale();

        $tab = $request->query('tab') === 'decided' ? 'decided' : 'pending';

        $allPending = $this->attendance->expiredQueue();

        $schools = $allPending
            ->map(fn ($l) => $l->deployment?->partnerSchool)
            ->filter()
            ->unique('id')
            ->sortBy('school_name')
            ->values();

        $schoolId = (int) $request->query('school');

        $pending = $schoolId
            ? $allPending->filter(fn ($l) => (int) $l->deployment?->partner_school_id === $schoolId)->values()
            : $allPending;

        $pendingGroups = $pending->groupBy(fn ($l) => $l->deployment?->partnerSchool?->school_name ?? 'No school');

        $decided = DailyLog::with(['student', 'deployment.partnerSchool', 'expiredDecider'])
            ->whereNotNull('expired_decision')
            ->latest('expired_decided_at')
            ->limit(50)
            ->get();

        return view('coordinator.expired.index', [
            'tab'           => $tab,
            'schoolId'      => $schoolId,
            'schools'       => $schools,
            'pendingCount'  => $allPending->count(),
            'pendingGroups' => $pendingGroups,
            'decided'       => $decided,
        ]);
    }

    public function accept(DailyLog $log)
    {
        $coordinator = $this->coordinator();

        return $this->run(fn () => $this->attendance->coordinatorAccept($log, $coordinator), 'Entry accepted and counted.');
    }

    public function edit(Request $request, DailyLog $log)
    {
        $data = $request->validate([
            'time_in'  => ['required', 'string', 'max:8'],
            'time_out' => ['required', 'string', 'max:8'],
            'reason'   => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $coordinator = $this->coordinator();

        return $this->run(
            fn () => $this->attendance->coordinatorEdit($log, $coordinator, $data['time_in'], $data['time_out'], $data['reason']),
            'Times saved and the entry counted.'
        );
    }

    public function reject(Request $request, DailyLog $log)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $coordinator = $this->coordinator();

        return $this->run(fn () => $this->attendance->coordinatorReject($log, $coordinator, $data['reason']), 'Entry rejected. It counts nothing.');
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
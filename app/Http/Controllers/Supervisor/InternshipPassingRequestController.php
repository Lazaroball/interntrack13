<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\Student;
use App\Models\Supervisor;
use DomainException;
use Illuminate\Http\Request;

/**
 * Internship Passing Requests. The coordinator passes the student first, which
 * sends the request here. The supervisor's pass is the final one.
 */
class InternshipPassingRequestController extends Controller
{
    private function supervisor(Request $request): Supervisor
    {
        return Supervisor::where('user_id', $request->user()->id)->firstOrFail();
    }

    /** Pending (waiting for this supervisor) and/or completed (passed by this supervisor). */
    private function visible($query, string $status, int $supervisorId)
    {
        $pending   = fn ($q) => $q->awaitingSupervisorPass($supervisorId);
        $completed = fn ($q) => $q->whereNotNull('internship_completed_at')
            ->where('internship_supervisor_passed_by', $supervisorId);

        return match ($status) {
            'pending'   => $query->where($pending),
            'completed' => $query->where($completed),
            default     => $query->where(fn ($w) => $w->where($pending)->orWhere($completed)),
        };
    }

    public function index(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $q       = trim((string) $request->get('q', ''));
        $status  = in_array($request->get('status'), ['pending', 'completed', 'all'], true)
            ? $request->get('status')
            : 'pending';
        $program = trim((string) $request->get('program', ''));
        $block   = trim((string) $request->get('block', ''));

        $query = $this->visible(
            Student::query()->with('deployments.partnerSchool'),
            $status,
            $supervisor->id
        );

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('student_number', 'like', "%{$q}%")
                    ->orWhere('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$q}%"]);
            });
        }

        if ($program !== '') {
            $query->where('program', $program);
        }

        if ($block !== '') {
            $query->where('block', $block);
        }

        $students = $query
            ->orderByDesc('internship_coordinator_passed_at')
            ->paginate(10)
            ->withQueryString();

        // Final grade of the evaluation the coordinator confirmed (latest wins).
        $evaluations = Evaluation::whereIn('student_id', $students->pluck('id'))
            ->whereNotNull('coordinator_confirmed_at')
            ->orderBy('coordinator_confirmed_at')
            ->get()
            ->keyBy('student_id');

        // Why a pending request cannot be passed yet (null = ready). The model decides.
        $students->getCollection()->each(function (Student $s) {
            $s->setAttribute('pass_blocker', $s->is_internship_pass_pending ? $s->internshipPassBlocker() : null);
        });

        // Filter options come from the students this supervisor can see.
        $programs = $this->visible(Student::query(), 'all', $supervisor->id)
            ->whereNotNull('program')->where('program', '!=', '')
            ->distinct()->orderBy('program')->pluck('program');

        $blocks = $this->visible(Student::query(), 'all', $supervisor->id)
            ->whereNotNull('block')->where('block', '!=', '')
            ->distinct()->orderBy('block')->pluck('block');

        $pendingCount = Student::awaitingSupervisorPass($supervisor->id)->count();

        return view('supervisor.internship-passing-requests.index', compact(
            'students', 'evaluations', 'programs', 'blocks', 'pendingCount',
            'q', 'status', 'program', 'block'
        ));
    }

    public function pass(Request $request, Student $student)
    {
        $supervisor = $this->supervisor($request);

        abort_unless(
            Student::awaitingSupervisorPass($supervisor->id)->whereKey($student->id)->exists(),
            403,
            'This student has no pending Internship Passing Request for you.'
        );

        try {
            $student->passInternshipAsSupervisor($supervisor->id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$student->full_name} passed. The Internship is complete and the student is now completed.");
    }
}
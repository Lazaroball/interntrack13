<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\Student;
use Illuminate\Http\Request;

/** Students who have an Internship grade. The coordinator passes them, which sends the request to the supervisor. */
class InternshipPassingController extends Controller
{
    public function index(Request $request)
    {
        $q      = trim((string) $request->get('q', ''));
        $block  = trim((string) $request->get('block', ''));
        $status = in_array($request->get('status'), ['ready', 'sent', 'completed', 'all'], true)
            ? $request->get('status')
            : 'ready';

        $query = Student::query()
            ->with('deployments.partnerSchool')
            ->whereHas('evaluations', fn ($e) => $e->whereNotNull('confirmed_at'));

        match ($status) {
            'ready'     => $query->whereNull('internship_coordinator_passed_at')->whereNull('internship_completed_at'),
            'sent'      => $query->whereNotNull('internship_coordinator_passed_at')->whereNull('internship_completed_at'),
            'completed' => $query->whereNotNull('internship_completed_at'),
            default     => null,
        };

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('student_number', 'like', "%{$q}%")
                    ->orWhere('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$q}%"]);
            });
        }

        if ($block !== '') {
            $query->where('block', $block);
        }

        $students = $query->orderBy('last_name')->orderBy('first_name')->paginate(10)->withQueryString();

        $evaluations = Evaluation::whereIn('student_id', $students->pluck('id'))
            ->whereNotNull('confirmed_at')
            ->orderBy('id')
            ->get()
            ->keyBy('student_id');

        // Why a student cannot be passed yet (null = ready). The model decides.
        $students->getCollection()->each(function (Student $s) {
            $pending = $s->internship_coordinator_passed_at === null && $s->internship_completed_at === null;
            $s->setAttribute('pass_blocker', $pending ? $s->internshipPassBlocker() : null);
        });

        $blocks = Student::whereHas('evaluations', fn ($e) => $e->whereNotNull('confirmed_at'))
            ->whereNotNull('block')->where('block', '!=', '')
            ->distinct()->orderBy('block')->pluck('block');

        return view('coordinator.internship-passing.index', compact('students', 'evaluations', 'blocks', 'q', 'status', 'block'));
    }
}
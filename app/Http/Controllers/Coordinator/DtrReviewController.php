<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DtrSubmission;
use App\Models\Student;
use App\Models\User;
use App\Services\DtrReport;
use App\Support\Notices;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The signed Daily Time Records (DTR) the Cooperating Teachers submitted.
 *  - Field Study: the program's Supervising Teacher checks them, the Coordinator only views.
 *  - Internship: the Coordinator checks them, the Supervising Teacher only views.
 * A confirmed DTR validates the student's hours. The Supervising Teacher version extends this class.
 */
class DtrReviewController extends Controller
{
    protected function rp(): string
    {
        return 'coordinator.dtr';
    }

    /** supervising_teacher | coordinator */
    protected function role(): string
    {
        return 'coordinator';
    }

    protected function roleLabel(): string
    {
        return 'Coordinator';
    }

    protected function navbar(): string
    {
        return 'coordinator.partials.navbar';
    }

    protected function reviewerName(): string
    {
        $c = auth()->user()?->coordinator;

        return ($c?->full_name ?? auth()->user()?->name ?? 'Coordinator') . ' (Coordinator)';
    }

    protected function scopeStudents($query)
    {
        return $query;
    }

    protected function authorizeStudent(Student $student): void
    {
    }

    protected function canReview(string $stage): bool
    {
        return DtrSubmission::checkerFor($stage) === $this->role();
    }

    /** Who the person looking at a view-only stage should ask. */
    protected function otherChecker(string $stage): string
    {
        return DtrSubmission::checkerFor($stage) === 'coordinator' ? 'the Coordinator' : 'the program\'s Supervising Teacher';
    }

    private function stageOf(Request $request, ?string $default = null): string
    {
        $stage = $request->input('stage', $request->query('stage', $default));

        abort_unless(in_array($stage, DtrReport::STAGES, true), 404);

        return $stage;
    }

    private function context(): array
    {
        return [
            'rp'        => $this->rp(),
            'navbar'    => $this->navbar(),
            'roleLabel' => $this->roleLabel(),
        ];
    }

    /** GET .../dtr?stage=&status=pending|returned|confirmed|all&search= */
    public function index(Request $request)
    {
        $stage  = in_array($request->query('stage'), DtrReport::STAGES, true) ? $request->query('stage') : 'all';
        $status = in_array($request->query('status'), ['pending', 'returned', 'confirmed', 'all'], true) ? $request->query('status') : 'pending';
        $search = trim((string) $request->query('search', ''));

        $base = fn () => DtrSubmission::query()->whereNotNull('submitted_at')
            ->whereHas('student', fn ($q) => $this->scopeStudents($q)->whereNull('archived_at'));

        $rows = $base()->with('student')
            ->when($stage !== 'all', fn ($q) => $q->where('stage', $stage))
            ->when($status === 'pending', fn ($q) => $q->awaiting())
            ->when($status === 'returned', fn ($q) => $q->returned())
            ->when($status === 'confirmed', fn ($q) => $q->whereNotNull('confirmed_at'))
            ->when($search !== '', fn ($q) => $q->whereHas('student', fn ($s) => $s->where(function ($w) use ($search) {
                $w->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('student_number', 'like', "%{$search}%");
            })))
            ->latest('submitted_at')->paginate(20)->withQueryString();

        $counts = [
            'pending'   => $base()->awaiting()->count(),
            'returned'  => $base()->returned()->count(),
            'confirmed' => $base()->whereNotNull('confirmed_at')->count(),
        ];

        return view('dtr.review.index', compact('rows', 'stage', 'status', 'search', 'counts') + [
            'checks' => fn (string $s) => $this->canReview($s),
        ] + $this->context());
    }

    /** GET .../dtr/{student}?stage= */
    public function show(Request $request, Student $student)
    {
        abort_if($student->archived_at !== null, 404);
        $this->authorizeStudent($student);

        $stage      = $this->stageOf($request);
        $submission = DtrSubmission::forStudent($student, $stage);

        abort_if(! $submission || ! $submission->submitted_at, 404);

        return view('dtr.review.show', [
            'student'    => $student,
            'stage'      => $stage,
            'submission' => $submission,
            'report'     => DtrReport::build($student, $stage),
            'signature'  => $submission->signatureDataUrl(),
            'canReview'  => $this->canReview($stage),
            'viewNote'   => 'View only. ' . ucfirst($this->otherChecker($stage)) . ' checks the ' . $stage . ' DTR.',
        ] + $this->context());
    }

    /** POST .../dtr/{student}/confirm */
    public function confirm(Request $request, Student $student)
    {
        $this->authorizeStudent($student);
        $stage = $this->stageOf($request);

        if (! $this->canReview($stage)) {
            return back()->with('error', 'Only ' . $this->otherChecker($stage) . ' can confirm this DTR.');
        }

        $name = $this->reviewerName();

        try {
            $submission = DB::transaction(function () use ($student, $stage, $name) {
                $row = DtrSubmission::where('student_id', $student->id)->where('stage', $stage)->lockForUpdate()->first();

                if (! $row || ! $row->submitted_at) {
                    throw new DomainException('There is no submitted DTR for this student.');
                }
                if ($row->isConfirmed()) {
                    throw new DomainException('This DTR is already confirmed.');
                }
                if ($row->isReturned()) {
                    throw new DomainException('This DTR was returned. Wait for the Cooperating Teacher to submit it again.');
                }
                if (! $row->hasSignedForm()) {
                    throw new DomainException('The DTR has no signature or photo.');
                }
                if ($row->isOutdated()) {
                    throw new DomainException('The hours changed after the teacher signed. Return it so the teacher signs again.');
                }

                $row->forceFill([
                    'confirmed_at'      => now(),
                    'confirmed_by_name' => $name,
                    'confirmed_by_role' => $this->role(),
                    'validated_hours'   => $row->total_hours,
                ])->save();

                return $row;
            });
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        Notices::student($student, 'dtr.validated', [
            'stage' => $stage,
            'hours' => Student::hm($submission->validated_hours),
        ], route('student.teaching-hours'));

        ActivityLog::record('Confirmed DTR', $stage, "Confirmed the {$stage} DTR of {$student->full_name}. Hours validated.", $student);

        return redirect()->route($this->rp() . '.show', ['student' => $student, 'stage' => $stage])
            ->with('success', 'The DTR is confirmed. The student\'s hours are validated.');
    }

    /** POST .../dtr/{student}/return */
    public function returnForChanges(Request $request, Student $student)
    {
        $this->authorizeStudent($student);
        $stage = $this->stageOf($request);

        if (! $this->canReview($stage)) {
            return back()->with('error', 'Only ' . $this->otherChecker($stage) . ' can return this DTR.');
        }

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [
            'reason.required' => 'Enter what the teacher needs to fix. The teacher will see this.',
            'reason.min'      => 'Please explain what needs to be fixed (at least 5 characters).',
        ]);

        $name   = $this->reviewerName();
        $reason = trim($data['reason']);
        $row    = null;

        try {
            DB::transaction(function () use ($student, $stage, $name, $reason, &$row) {
                $row = DtrSubmission::where('student_id', $student->id)->where('stage', $stage)->lockForUpdate()->first();

                if (! $row || ! $row->submitted_at) {
                    throw new DomainException('There is no submitted DTR for this student.');
                }
                if ($row->isConfirmed()) {
                    throw new DomainException('This DTR is already confirmed and cannot be returned.');
                }
                if ($row->isReturned()) {
                    throw new DomainException('This DTR was already returned. It is waiting for the teacher.');
                }

                $row->forceFill(['returned_at' => now(), 'return_reason' => $reason, 'returned_by_name' => $name])->save();
            });
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        try {
            Notices::users([User::find($row->cooperating_teacher_user_id)], 'dtr.returned', [
                'student' => $student->full_name, 'stage' => $stage, 'reason' => $reason,
            ], route('teacher.dtr.form', ['student' => $student, 'stage' => $stage]));
        } catch (\Throwable $e) {
            report($e);
        }

        ActivityLog::record('Returned DTR', $stage, "Returned the {$stage} DTR of {$student->full_name} to the Cooperating Teacher.", $student);

        return redirect()->route($this->rp() . '.show', ['student' => $student, 'stage' => $stage])
            ->with('success', 'The DTR was returned to the Cooperating Teacher, who was notified.');
    }

    /** GET .../dtr/{student}/photo?stage= */
    public function photo(Request $request, Student $student)
    {
        $this->authorizeStudent($student);

        $submission = DtrSubmission::forStudent($student, $this->stageOf($request));

        abort_if(! $submission || ! $submission->form_photo_path, 404);
        abort_unless(Storage::disk('local')->exists($submission->form_photo_path), 404);

        return Storage::disk('local')->response($submission->form_photo_path);
    }

    /** GET .../dtr/{student}/pdf?stage= */
    public function pdf(Request $request, Student $student)
    {
        $this->authorizeStudent($student);

        return DtrReport::pdf($student, $this->stageOf($request));
    }
}

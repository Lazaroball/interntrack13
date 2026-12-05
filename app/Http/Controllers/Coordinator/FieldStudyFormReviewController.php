<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\FieldStudySchoolGrade;
use App\Models\FieldStudySchoolGradeRevision;
use App\Models\Student;
use App\Models\User;
use App\Notifications\FieldStudyFormReturned;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The Cooperating Teacher's Field Study 2 grading form.
 * The program's Supervising Teacher checks the encoded grade against the photo, then
 * confirms it or returns it to the Cooperating Teacher for changes. Confirmed = final.
 * The coordinator can only view (this class). The Supervising Teacher version extends it.
 */
class FieldStudyFormReviewController extends Controller
{
    /** Route name prefix of these pages. */
    protected function rp(): string
    {
        return 'coordinator.field-study-forms';
    }

    /** Can this user confirm / return forms? The coordinator only views. */
    protected function canReview(): bool
    {
        return false;
    }

    /** Limit to the students this user may see (the coordinator sees everyone). */
    protected function scopeStudents($query)
    {
        return $query;
    }

    protected function authorizeStudent(Student $student): void
    {
    }

    protected function viewContext(?Student $student = null): array
    {
        $st = $student ? \App\Models\SupervisingTeacher::forProgram($student->program) : null;

        return [
            'rp'        => $this->rp(),
            'navbar'    => 'coordinator.partials.navbar',
            'roleLabel' => 'Coordinator',
            'canReview' => $this->canReview(),
            'viewOnlyNote' => 'View only. The program\'s Supervising Teacher confirms or returns these forms'
                . ($student ? ($st ? " ({$st->full_name})." : '. No Supervising Teacher is assigned to ' . ($student->program ?: 'this program') . ' yet.') : '.'),
        ];
    }

    /**
     * Columns and labels written when confirming / returning.
     * @return array{confirm: array, return: array, by: string, confirm_action: string, return_action: string}
     */
    protected function reviewer(Request $request): array
    {
        abort(403, 'The coordinator can only view the Cooperating Teacher forms.');
    }

    /** GET /coordinator/field-study-forms?status=pending|returned|confirmed|all&search= */
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        $search = trim((string) $request->query('search', ''));

        if (! in_array($status, ['pending', 'returned', 'confirmed', 'all'], true)) {
            $status = 'pending';
        }

        $forms = FieldStudySchoolGrade::with('student')
            ->whereNotNull('submitted_at')
            ->whereHas('student', function ($q) use ($search) {
                $this->scopeStudents($q);
                $q->whereNull('archived_at');

                if ($search !== '') {
                    $q->where(function ($w) use ($search) {
                        $w->where('first_name', 'like', "%{$search}%")
                          ->orWhere('last_name', 'like', "%{$search}%")
                          ->orWhere('student_number', 'like', "%{$search}%");
                    });
                }
            })
            ->when($status === 'pending', fn ($q) => $q->whereNull('confirmed_at')->whereNull('returned_at'))
            ->when($status === 'returned', fn ($q) => $q->whereNull('confirmed_at')->whereNotNull('returned_at'))
            ->when($status === 'confirmed', fn ($q) => $q->whereNotNull('confirmed_at'))
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        $mine = fn ($q) => $q->whereHas('student', fn ($s) => $this->scopeStudents($s));

        $counts = [
            'pending'   => $mine(FieldStudySchoolGrade::awaitingConfirmation())->count(),
            'returned'  => $mine(FieldStudySchoolGrade::returned())->count(),
            'confirmed' => $mine(FieldStudySchoolGrade::whereNotNull('confirmed_at'))->count(),
        ];

        return view('coordinator.field-study-forms.index', compact('forms', 'status', 'search', 'counts') + $this->viewContext());
    }

    /** GET /coordinator/field-study-forms/{student} */
    public function show(Student $student)
    {
        abort_if($student->archived_at !== null, 404);
        $this->authorizeStudent($student);

        $form = $student->fieldStudySchoolGrade;

        abort_if(! $form || ! $form->submitted_at, 404);

        $form->load(['confirmer', 'returner', 'stConfirmer', 'stReturner']);

        return view('coordinator.field-study-forms.show', [
            'student' => $student,
            'form'    => $form,
            'history' => FieldStudySchoolGradeRevision::where('student_id', $student->id)->orderBy('id')->get(),
        ] + $this->viewContext($student));
    }

    /** POST /coordinator/field-study-forms/{student}/confirm  (grade matches the photo) */
    public function confirm(Request $request, Student $student)
    {
        $this->authorizeStudent($student);

        if (! $this->canReview()) {
            return back()->with('error', 'Only the program\'s Supervising Teacher can confirm this form.');
        }

        $by = $this->reviewer($request);

        try {
            DB::transaction(function () use ($student, $by) {
                $form = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if (! $form || ! $form->submitted_at) {
                    throw new DomainException('There is no submitted form for this student.');
                }

                if ($form->confirmed_at) {
                    throw new DomainException('This form is already confirmed.');
                }

                if ($form->returned_at) {
                    throw new DomainException('This form was returned to the teacher. Wait for the teacher to resubmit it.');
                }

                if (empty($form->form_photo_path)) {
                    throw new DomainException('The photo of the signed form is missing.');
                }

                $form->forceFill(array_merge(['confirmed_at' => now()], $by['confirm']))->save();

                FieldStudySchoolGradeRevision::log($form, $by['confirm_action'], [
                    'old_grade' => $form->school_grade,
                    'new_grade' => $form->school_grade,
                ]);
            });
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $student->syncFieldStudyResult(2);

        ActivityLog::record('Confirmed grading form', 'Field Study', "Confirmed the school grade of {$student->full_name}.", $student);

        return redirect()->route($this->rp() . '.show', $student)
            ->with('success', 'The school grade is confirmed. It is now final and visible to the student.');
    }

    /** POST /coordinator/field-study-forms/{student}/return  (sends it back to the teacher) */
    public function returnForChanges(Request $request, Student $student)
    {
        $this->authorizeStudent($student);

        if (! $this->canReview()) {
            return back()->with('error', 'Only the program\'s Supervising Teacher can return this form.');
        }

        $by = $this->reviewer($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Enter what the teacher needs to fix. The teacher will see this.',
            'reason.min'      => 'Please explain what needs to be fixed (at least 5 characters).',
        ]);

        $reason = trim($validated['reason']);
        $form   = null;

        try {
            DB::transaction(function () use ($student, $by, $reason, &$form) {
                $form = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if (! $form || ! $form->submitted_at) {
                    throw new DomainException('There is no submitted form for this student.');
                }

                if ($form->confirmed_at) {
                    throw new DomainException('This form is already confirmed and cannot be returned.');
                }

                if ($form->returned_at) {
                    throw new DomainException('This form was already returned. It is waiting for the teacher.');
                }

                $form->forceFill(array_merge([
                    'returned_at'   => now(),
                    'return_reason' => $reason,
                ], $by['return']))->save();

                FieldStudySchoolGradeRevision::log($form, $by['return_action'], [
                    'old_grade' => $form->school_grade,
                    'new_grade' => $form->school_grade,
                    'reason'    => $reason,
                ]);
            });
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        // Tell the Cooperating Teacher. A failure here must not undo the return.
        try {
            $teacherUser = $form->cooperatingTeacher?->user
                ?? User::find($form->cooperating_teacher_user_id);

            $teacherUser?->notify(new FieldStudyFormReturned(
                $student->id,
                $student->full_name,
                $reason,
                $by['by'],
            ));
        } catch (\Throwable $e) {
            report($e);
        }

        ActivityLog::record(
            'Returned grading form',
            'Field Study',
            "Returned the school grading form of {$student->full_name} to the Cooperating Teacher for changes.",
            $student
        );

        return redirect()->route($this->rp() . '.show', $student)
            ->with('success', 'The form was returned to the Cooperating Teacher, who was notified.');
    }

    /** GET /coordinator/field-study-forms/{student}/photo */
    public function photo(Student $student)
    {
        $this->authorizeStudent($student);

        $form = $student->fieldStudySchoolGrade;

        abort_if(! $form || empty($form->form_photo_path), 404);
        abort_unless(Storage::disk('local')->exists($form->form_photo_path), 404);

        return Storage::disk('local')->response($form->form_photo_path);
    }
}
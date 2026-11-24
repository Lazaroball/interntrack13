<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\CooperatingTeacher;
use App\Models\HeadUnavailabilityReport;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Reports from the teacher to the coordinator (the shared report system). */
class TeacherReportController extends Controller
{
    private const LOCKED = 'The coordinator already reviewed this report, so it can no longer be changed.';

    private function teacher(Request $request): CooperatingTeacher
    {
        return $request->attributes->get('teacher');
    }

    /** The report must belong to this teacher. */
    private function owned(Request $request, HeadUnavailabilityReport $report): HeadUnavailabilityReport
    {
        abort_unless(
            $report->reporter_type === HeadUnavailabilityReport::REPORTER_TEACHER
            && (int) $report->cooperating_teacher_id === (int) $this->teacher($request)->id,
            403
        );

        return $report;
    }

    private function rules(): array
    {
        return [
            'category'   => ['required', Rule::in(array_keys(HeadUnavailabilityReport::REPORT_CATEGORIES))],
            'subject'    => ['required', 'string', 'min:3', 'max:' . HeadUnavailabilityReport::SUBJECT_MAX],
            'note'       => ['required', 'string', 'min:3', 'max:' . HeadUnavailabilityReport::TEACHER_NOTE_MAX],
            'student_id' => ['nullable', 'integer'],
            'attachment' => [
                'nullable', 'file', 'max:20480', // 20 MB
                'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm',
            ],
            'remove_attachment' => ['nullable', 'boolean'],
        ];
    }

    private function messages(): array
    {
        return [
            'category.required'    => 'Choose a category.',
            'category.in'          => 'Choose a valid category.',
            'attachment.max'       => 'The file is too large. The limit is 20 MB.',
            'attachment.mimetypes' => 'Attach a photo (JPG, PNG, WebP) or a short video (MP4, MOV, WebM).',
        ];
    }

    /** Null when no student was chosen; false when the student is not from this school. */
    private function studentId(CooperatingTeacher $teacher, $value): int|null|false
    {
        if (! filled($value)) {
            return null;
        }

        $student = Student::find($value);

        return ($student && $teacher->servesStudent($student)) ? $student->id : false;
    }

    public function index(Request $request)
    {
        $teacher = $this->teacher($request);

        $reports = HeadUnavailabilityReport::with('student')
            ->where('cooperating_teacher_id', $teacher->id)
            ->latest()
            ->paginate(15);

        return view('teacher.reports.index', compact('teacher', 'reports'));
    }

    public function create(Request $request)
    {
        $teacher = $this->teacher($request);

        return view('teacher.reports.create', [
            'teacher'    => $teacher,
            'report'     => null,
            'categories' => HeadUnavailabilityReport::REPORT_CATEGORIES,
            'students'   => $teacher->studentsQuery()->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $teacher = $this->teacher($request);
        $data    = $request->validate($this->rules(), $this->messages());

        $studentId = $this->studentId($teacher, $data['student_id'] ?? null);

        if ($studentId === false) {
            return back()->withInput()->withErrors(['student_id' => 'Choose a student from your school.']);
        }

        $path = null;
        $type = null;

        if ($file = $request->file('attachment')) {
            $path = $file->store('report-attachments/' . $teacher->id, 'local');
            $type = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
        }

        $report = HeadUnavailabilityReport::create([
            'reporter_type'          => HeadUnavailabilityReport::REPORTER_TEACHER,
            'cooperating_teacher_id' => $teacher->id,
            'partner_school_id'      => $teacher->partner_school_id,
            'student_id'             => $studentId,
            'category'               => $data['category'],
            'subject'                => trim($data['subject']),
            'note'                   => trim($data['note']),
            'attachment_path'        => $path,
            'attachment_type'        => $type,
            'status'                 => HeadUnavailabilityReport::STATUS_OPEN,
        ]);

        return redirect()->route('teacher.reports.show', $report)->with('success', 'Report sent to the coordinator.');
    }

    public function show(Request $request, HeadUnavailabilityReport $report)
    {
        $report = $this->owned($request, $report)->load('student');

        return view('teacher.reports.show', [
            'teacher' => $this->teacher($request),
            'report'  => $report,
        ]);
    }

    public function edit(Request $request, HeadUnavailabilityReport $report)
    {
        $teacher = $this->teacher($request);
        $report  = $this->owned($request, $report);

        if (! $report->can_teacher_change) {
            return redirect()->route('teacher.reports.show', $report)->with('error', self::LOCKED);
        }

        return view('teacher.reports.edit', [
            'teacher'    => $teacher,
            'report'     => $report,
            'categories' => HeadUnavailabilityReport::REPORT_CATEGORIES,
            'students'   => $teacher->studentsQuery()->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function update(Request $request, HeadUnavailabilityReport $report)
    {
        $teacher = $this->teacher($request);
        $report  = $this->owned($request, $report);
        $data    = $request->validate($this->rules(), $this->messages());

        $studentId = $this->studentId($teacher, $data['student_id'] ?? null);

        if ($studentId === false) {
            return back()->withInput()->withErrors(['student_id' => 'Choose a student from your school.']);
        }

        $oldPath  = null;
        $changed  = true;

        DB::transaction(function () use ($report, $request, $data, $studentId, $teacher, &$oldPath, &$changed) {
            // Locked row: the coordinator cannot review it while we save.
            $fresh = HeadUnavailabilityReport::lockForUpdate()->findOrFail($report->id);

            if (! $fresh->can_teacher_change) {
                $changed = false;

                return;
            }

            $path = $fresh->attachment_path;
            $type = $fresh->attachment_type;

            if ($file = $request->file('attachment')) {
                $oldPath = $path;
                $path    = $file->store('report-attachments/' . $teacher->id, 'local');
                $type    = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
            } elseif ($request->boolean('remove_attachment')) {
                $oldPath = $path;
                $path    = null;
                $type    = null;
            }

            $fresh->update([
                'student_id'      => $studentId,
                'category'        => $data['category'],
                'subject'         => trim($data['subject']),
                'note'            => trim($data['note']),
                'attachment_path' => $path,
                'attachment_type' => $type,
            ]);
        });

        if (! $changed) {
            return redirect()->route('teacher.reports.show', $report)->with('error', self::LOCKED);
        }

        if ($oldPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return redirect()->route('teacher.reports.show', $report)->with('success', 'Report updated.');
    }

    public function destroy(Request $request, HeadUnavailabilityReport $report)
    {
        $report = $this->owned($request, $report);
        $path   = null;
        $gone   = true;

        DB::transaction(function () use ($report, &$path, &$gone) {
            $fresh = HeadUnavailabilityReport::lockForUpdate()->findOrFail($report->id);

            if (! $fresh->can_teacher_change) {
                $gone = false;

                return;
            }

            $path = $fresh->attachment_path;
            $fresh->delete();
        });

        if (! $gone) {
            return redirect()->route('teacher.reports.show', $report)->with('error', self::LOCKED);
        }

        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        return redirect()->route('teacher.reports.index')->with('success', 'Report deleted.');
    }

    /** Private attachment: only the teacher who sent it. */
    public function attachment(Request $request, HeadUnavailabilityReport $report)
    {
        $report = $this->owned($request, $report);

        abort_unless($report->has_attachment && Storage::disk('local')->exists($report->attachment_path), 404);

        return Storage::disk('local')->response($report->attachment_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
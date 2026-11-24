<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\HeadUnavailabilityReport;
use App\Models\Student;
use App\Models\StudentHeadAssignment;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Reports from a Student Head to the coordinator (the shared report system). */
class StudentHeadReportController extends Controller
{
    private const LOCKED = 'The coordinator already reviewed this report, so it can no longer be changed.';

    public function __construct(private AttendanceService $attendance)
    {
    }

    private function head(Request $request): Student
    {
        return $request->attributes->get('head');
    }

    private function assignment(Request $request): StudentHeadAssignment
    {
        return $request->attributes->get('head_assignment');
    }

    /** The report must belong to this head. */
    private function owned(Request $request, HeadUnavailabilityReport $report): HeadUnavailabilityReport
    {
        abort_unless(
            $report->reporter_type === HeadUnavailabilityReport::REPORTER_HEAD
            && (int) $report->reported_by === (int) $this->head($request)->id,
            403
        );

        return $report;
    }

    /** Students of the head's own school, program and block. */
    private function students(Student $head)
    {
        return Student::whereIn('id', $this->attendance->reviewableStudentIds($head))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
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

    /** Null when no student was chosen; false when the student is not in the head's block. */
    private function studentId(Student $head, $value): int|null|false
    {
        if (! filled($value)) {
            return null;
        }

        $student = Student::whereIn('id', $this->attendance->reviewableStudentIds($head))->find($value);

        return $student ? $student->id : false;
    }

    private function form(Request $request, ?HeadUnavailabilityReport $report)
    {
        $head = $this->head($request);

        return view('student.head.reports.form', [
            'student'    => $head,
            'assignment' => $this->assignment($request),
            'report'     => $report,
            'categories' => HeadUnavailabilityReport::REPORT_CATEGORIES,
            'students'   => $this->students($head),
        ]);
    }

    public function index(Request $request)
    {
        $head = $this->head($request);

        $reports = HeadUnavailabilityReport::with('student')
            ->where('reporter_type', HeadUnavailabilityReport::REPORTER_HEAD)
            ->where('reported_by', $head->id)
            ->latest()
            ->paginate(15);

        return view('student.head.reports.index', [
            'student'    => $head,
            'assignment' => $this->assignment($request),
            'reports'    => $reports,
        ]);
    }

    public function create(Request $request)
    {
        return $this->form($request, null);
    }

    public function store(Request $request)
    {
        $head       = $this->head($request);
        $assignment = $this->assignment($request);
        $data       = $request->validate($this->rules(), $this->messages());

        $studentId = $this->studentId($head, $data['student_id'] ?? null);

        if ($studentId === false) {
            return back()->withInput()->withErrors(['student_id' => 'Choose a student from your block.']);
        }

        $path = null;
        $type = null;

        if ($file = $request->file('attachment')) {
            $path = $file->store('report-attachments/head-' . $head->id, 'local');
            $type = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
        }

        $report = HeadUnavailabilityReport::create([
            'reporter_type'     => HeadUnavailabilityReport::REPORTER_HEAD,
            'reported_by'       => $head->id,
            'partner_school_id' => $assignment->partner_school_id,
            'program'           => $assignment->program,
            'block'             => (string) $assignment->block,
            'student_id'        => $studentId,
            'category'          => $data['category'],
            'subject'           => trim($data['subject']),
            'note'              => trim($data['note']),
            'attachment_path'   => $path,
            'attachment_type'   => $type,
            'status'            => HeadUnavailabilityReport::STATUS_OPEN,
        ]);

        return redirect()->route('student.head.reports.show', $report)->with('success', 'Report sent to the coordinator.');
    }

    public function show(Request $request, HeadUnavailabilityReport $report)
    {
        $report = $this->owned($request, $report)->load('student');

        return view('student.head.reports.show', [
            'student'    => $this->head($request),
            'assignment' => $this->assignment($request),
            'report'     => $report,
        ]);
    }

    public function edit(Request $request, HeadUnavailabilityReport $report)
    {
        $report = $this->owned($request, $report);

        if (! $report->can_teacher_change) {
            return redirect()->route('student.head.reports.show', $report)->with('error', self::LOCKED);
        }

        return $this->form($request, $report);
    }

    public function update(Request $request, HeadUnavailabilityReport $report)
    {
        $head   = $this->head($request);
        $report = $this->owned($request, $report);
        $data   = $request->validate($this->rules(), $this->messages());

        $studentId = $this->studentId($head, $data['student_id'] ?? null);

        if ($studentId === false) {
            return back()->withInput()->withErrors(['student_id' => 'Choose a student from your block.']);
        }

        $oldPath = null;
        $changed = true;

        DB::transaction(function () use ($report, $request, $data, $studentId, $head, &$oldPath, &$changed) {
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
                $path    = $file->store('report-attachments/head-' . $head->id, 'local');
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
            return redirect()->route('student.head.reports.show', $report)->with('error', self::LOCKED);
        }

        if ($oldPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return redirect()->route('student.head.reports.show', $report)->with('success', 'Report updated.');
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
            return redirect()->route('student.head.reports.show', $report)->with('error', self::LOCKED);
        }

        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        return redirect()->route('student.head.reports.index')->with('success', 'Report deleted.');
    }

    /** Private attachment: only the head who sent it. */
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
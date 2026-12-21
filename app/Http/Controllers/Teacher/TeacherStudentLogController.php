<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\CooperatingTeacher;
use App\Models\DailyLog;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Student Logs (read only).
 *
 * Shows the attendance entries of the students who are CURRENTLY deployed at
 * the Cooperating Teacher's own partner school. No actions, no photos, no totals.
 * Reviewing still happens on the Attendance page.
 */
class TeacherStudentLogController extends Controller
{
    /** A PDF holds at most this many rows (keeps memory safe). */
    private const PDF_MAX_ROWS = 1500;

    private function teacher(Request $request): CooperatingTeacher
    {
        return $request->attributes->get('teacher');
    }

    /** Statuses the filter accepts (value => label). */
    private function statusOptions(): array
    {
        return [
            DailyLog::STATUS_COMPLETED   => 'Completed',
            DailyLog::STATUS_IN_PROGRESS => 'In Progress',
            DailyLog::STATUS_CANCELLED   => 'Cancelled',
        ];
    }

    /** Only logs made at this school, by students still deployed here. */
    private function baseQuery(CooperatingTeacher $teacher): Builder
    {
        return $teacher->logsQuery()
            ->whereIn('student_id', $teacher->studentsQuery()->select('id'))
            ->with([
                'student:id,first_name,middle_name,last_name,student_number,program,block',
                'deployment:id,program',
                'timeInTeacher', 'timeInReviewer',
                'timeOutTeacher', 'timeOutReviewer',
            ]);
    }

    private function parseDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function applyFilters(Builder $query, Request $request): array
    {
        $status = $request->query('status');
        $status = array_key_exists((string) $status, $this->statusOptions()) ? $status : '';
        $from   = $this->parseDate($request->query('from'));
        $to     = $this->parseDate($request->query('to'));

        $query
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to));

        return compact('status', 'from', 'to');
    }

    /** Query + filters for the list page and its PDF (same rules for both). */
    private function listQuery(Request $request, CooperatingTeacher $teacher): array
    {
        $search    = trim((string) $request->query('search'));
        $studentId = (int) $request->query('student');

        $query   = $this->baseQuery($teacher);
        $filters = $this->applyFilters($query, $request);

        $query
            ->when($studentId > 0, fn ($q) => $q->where('student_id', $studentId))
            ->when($search !== '', fn ($q) => $q->whereHas('student', function ($s) use ($search) {
                $s->where(function ($w) use ($search) {
                    $w->where('first_name', 'like', "%{$search}%")
                      ->orWhere('last_name', 'like', "%{$search}%")
                      ->orWhere('student_number', 'like', "%{$search}%");
                });
            }));

        $query->orderByDesc('date')->orderByDesc('id');

        return [$query, $filters, $search, $studentId];
    }

    /** Short "what is filtered" lines for the PDF header. */
    private function filterSummary(array $filters, string $search = '', ?Student $student = null): array
    {
        $lines = [];

        if ($student) {
            $lines[] = 'Student: ' . $student->full_name;
        }
        if ($search !== '') {
            $lines[] = 'Search: ' . $search;
        }
        if ($filters['status'] !== '') {
            $lines[] = 'Status: ' . ($this->statusOptions()[$filters['status']] ?? $filters['status']);
        }
        if ($filters['from'] || $filters['to']) {
            $lines[] = 'Dates: ' . ($filters['from'] ?: 'start') . ' to ' . ($filters['to'] ?: 'today');
        }

        return $lines;
    }

    /** GET /teacher/student-logs?student=&search=&status=&from=&to= */
    public function index(Request $request)
    {
        $teacher = $this->teacher($request);

        [$query, $filters, $search, $studentId] = $this->listQuery($request, $teacher);

        $logs = $query->paginate(25)->withQueryString();

        $students = $teacher->studentsQuery()
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'student_number']);

        return view('teacher.logs.index', [
            'teacher'   => $teacher,
            'logs'      => $logs,
            'students'  => $students,
            'statuses'  => $this->statusOptions(),
            'search'    => $search,
            'studentId' => $studentId ?: '',
        ] + $filters);
    }

    /** GET /teacher/student-logs/pdf  (same filters as the list) */
    public function pdf(Request $request)
    {
        $teacher = $this->teacher($request);

        [$query, $filters, $search, $studentId] = $this->listQuery($request, $teacher);

        $student = $studentId > 0
            ? $teacher->studentsQuery()->whereKey($studentId)->first()
            : null;

        $logs = $query->limit(self::PDF_MAX_ROWS)->get();

        return Pdf::loadView('teacher.logs.pdf', [
            'teacher'     => $teacher,
            'student'     => $student,
            'logs'        => $logs,
            'showStudent' => true,
            'filters'     => $this->filterSummary($filters, $search, $student),
            'truncated'   => $logs->count() >= self::PDF_MAX_ROWS,
        ])->setPaper('a4', 'landscape')->stream('student-logs.pdf');
    }

    /** GET /teacher/student-logs/{student}?status=&from=&to= */
    public function student(Request $request, Student $student)
    {
        $teacher = $this->teacher($request);

        // Only a student currently deployed at this CT's school.
        abort_unless($teacher->servesStudent($student), 403);

        $query   = $this->baseQuery($teacher)->where('student_id', $student->id);
        $filters = $this->applyFilters($query, $request);

        $logs = $query->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();

        $deployment = $teacher->activeDeployments()->where('student_id', $student->id)->latest('id')->first();

        return view('teacher.logs.student', [
            'teacher'    => $teacher,
            'student'    => $student,
            'deployment' => $deployment,
            'logs'       => $logs,
            'statuses'   => $this->statusOptions(),
        ] + $filters);
    }

    /** GET /teacher/student-logs/{student}/pdf */
    public function studentPdf(Request $request, Student $student)
    {
        $teacher = $this->teacher($request);

        abort_unless($teacher->servesStudent($student), 403);

        $query   = $this->baseQuery($teacher)->where('student_id', $student->id);
        $filters = $this->applyFilters($query, $request);

        $logs = $query->orderByDesc('date')->orderByDesc('id')->limit(self::PDF_MAX_ROWS)->get();

        return Pdf::loadView('teacher.logs.pdf', [
            'teacher'     => $teacher,
            'student'     => $student,
            'logs'        => $logs,
            'showStudent' => false,
            'filters'     => $this->filterSummary($filters, '', null),
            'truncated'   => $logs->count() >= self::PDF_MAX_ROWS,
        ])->setPaper('a4', 'landscape')->stream('student-logs-' . $student->student_number . '.pdf');
    }

    /** GET /teacher/student-logs/{student}/dtr?stage=&from=&to=  (the Daily Time Record the teacher signs) */
    public function dtr(Request $request, Student $student)
    {
        $teacher = $this->teacher($request);

        abort_unless($teacher->servesStudent($student), 403);

        return \App\Services\DtrReport::pdf(
            $student,
            $request->query('stage'),
            $request->query('from'),
            $request->query('to'),
            $teacher->partner_school_id
        );
    }
}

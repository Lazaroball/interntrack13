<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\StudentReportBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class StudentReportController extends Controller
{
    public function __construct(private StudentReportBuilder $builder) {}

    /** Route prefix, menu and heading of the page. The Admin version extends this class. */
    protected function ctx(): array
    {
        return ['rp' => 'coordinator', 'navbar' => 'coordinator.partials.navbar', 'roleLabel' => 'Coordinator'];
    }

    /** GET /coordinator/student-reports?search=&stage=&program=&block=&year= */
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $stage   = in_array($request->query('stage'), ['Field Study', 'Internship'], true) ? $request->query('stage') : '';
        $program = $request->query('program');
        $block   = $request->query('block');
        $year    = $request->query('year');

        $students = Student::query()
            ->whereNull('archived_at')                       // archived students are excluded
            ->when($stage !== '', fn ($q) => $q->onActivityStage($stage))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('student_number', 'like', "%{$search}%")
                    ->orWhereRaw("CONCAT(first_name,' ',last_name) LIKE ?", ["%{$search}%"]);
            }))
            ->when($program !== null && $program !== '', fn ($q) => $q->where('program', $program))
            ->when($block !== null && $block !== '', fn ($q) => $q->where('block', $block))
            ->when($year !== null && $year !== '', fn ($q) => $q->where('year_level', (int) $year))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(20)->withQueryString();

        $rows = $students->getCollection()
            ->mapWithKeys(fn (Student $s) => [$s->id => $this->builder->build($s, false)]);

        $distinct = fn (string $col) => Student::whereNull('archived_at')
            ->whereNotNull($col)->where($col, '!=', '')
            ->distinct()->orderBy($col)->pluck($col);

        return view('coordinator.student-reports.index', [
            'students' => $students,
            'rows'     => $rows,
            'programs' => $distinct('program'),
            'blocks'   => $distinct('block'),
            'years'    => $distinct('year_level'),
            'search'   => $search, 'stage' => $stage, 'program' => $program, 'block' => $block, 'year' => $year,
        ] + $this->ctx());
    }

    /** GET /coordinator/student-reports/{student} */
    public function show(Student $student)
    {
        abort_if($student->archived_at !== null, 404);

        $report = $this->builder->build($student);

        // Only the stage the student is in: a Field Study student shows Field Study, an Internship student Internship.
        $dtrs = collect([$report['stage']])->map(fn ($stage) => [
            'stage'      => $stage,
            'submission' => \App\Models\DtrSubmission::forStudent($student, $stage),
            'hours'      => \App\Services\DtrReport::countedHours($student, $stage),
        ]);

        return view('coordinator.student-reports.show', ['r' => $report, 'dtrs' => $dtrs] + $this->ctx());
    }

    /** GET /coordinator/student-reports/{student}/pdf */
    public function pdf(Student $student)
    {
        abort_if($student->archived_at !== null, 404);

        return Pdf::loadView('coordinator.student-reports.pdf', ['r' => $this->builder->build($student)])
            ->setPaper('a4', 'portrait')
            ->stream('student-report-' . $student->student_number . '.pdf');
    }

    /** GET /coordinator/student-reports/{student}/dtr?stage=&from=&to= */
    public function dtr(Request $request, Student $student)
    {
        abort_if($student->archived_at !== null, 404);

        return \App\Services\DtrReport::pdf($student, $request->query('stage'), $request->query('from'), $request->query('to'));
    }
}

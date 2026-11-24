<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GradeController extends Controller
{
    /**
     * GET /coordinator/grades
     * Landing page with a link to the Field Study grades and the Internship grades.
     *
     * View: coordinator.grades.index
     */
    public function index()
    {
        return view('coordinator.grades.index');
    }

    /*
    |--------------------------------------------------------------------------
    | Field Study 1 / 2 grades (computed from the checked Activities)
    |--------------------------------------------------------------------------
    */

    /**
     * GET /coordinator/grades/field-study
     *  FS1 = 100% activities
     *  FS2 = 50% activities + 50% school form (Cooperating Teacher), once confirmed
     *  Total Grade = average of the FS1 final grade and the FS2 final grade
     *
     * Filters: ?search= ?program= ?block= ?sort=asc|desc (last name, default A to Z)
     *
     * Listed: students on the Field Study track, plus students who moved to the
     * Internship track but did Field Study before (their old grades stay visible).
     *
     * View: coordinator.grades.field-study
     */
    public function fieldStudy(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $block   = $request->query('block');
        $program = $request->query('program');
        $sort    = $request->query('sort') === 'desc' ? 'desc' : 'asc';

        $students = Student::query()
            ->whereNull('archived_at')
            ->where('field_study_status', 'accepted')
            ->where(fn ($w) => $w
                ->whereRaw("LOWER(TRIM(COALESCE(program_type, ''))) != 'internship'")
                ->orWhere(fn ($h) => $h->withFieldStudyHistory()))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT(first_name,' ',last_name) LIKE ?", ["%{$search}%"]);
                });
            })
            ->when($program !== null && $program !== '', fn ($q) => $q->where('program', $program))
            ->when($block !== null && $block !== '', fn ($q) => $q->where('block', $block))
            ->with(['fieldStudyGrades', 'fieldStudySchoolGrade'])
            ->orderBy('last_name', $sort)
            ->orderBy('first_name', $sort)
            ->paginate(20)
            ->withQueryString();

        $passing = (float) config('grading.passing_grade', 75);

        // Live breakdown per student and level (activity grade comes from Activity::summaryFor).
        $breakdowns = $students->getCollection()->mapWithKeys(fn (Student $s) => [
            $s->id => [1 => $s->fieldStudyBreakdown(1), 2 => $s->fieldStudyBreakdown(2)],
        ]);

        // Total Grade = (FS1 final + FS2 final) / 2. Only when BOTH levels have a final grade.
        $totals = $breakdowns->map(function (array $b) use ($passing) {
            $f1 = $b[1]['final_grade'] ?? null;
            $f2 = $b[2]['final_grade'] ?? null;

            if ($f1 === null || $f2 === null) {
                return ['grade' => null, 'result' => null];
            }

            $total = round(($f1 + $f2) / 2, 2);

            return ['grade' => $total, 'result' => $total >= $passing ? 'passed' : 'failed'];
        });

        // Which students have an approved, still-open Field Study deployment (one query).
        $deployed = Deployment::where('program', 'Field Study')
            ->whereNotNull('supervisor_id')
            ->whereNull('completed_at')
            ->whereIn('student_id', $students->pluck('id'))
            ->pluck('student_id')
            ->flip();

        // Pass Student button state. One button completes the whole Field Study,
        // so it never depends on whether Field Study 1 was marked done.
        // The Student model decides (single source of truth).
        $pass = $students->getCollection()->mapWithKeys(function (Student $s) use ($deployed) {
            if ($s->field_study_completed_at !== null) {
                return [$s->id => ['done' => true, 'blocker' => null]];
            }

            $blocker = $deployed->has($s->id)
                ? $s->fieldStudyPassBlocker(2)
                : 'No approved Field Study deployment.';

            return [$s->id => ['done' => false, 'blocker' => $blocker]];
        });

        $programs = Student::whereNotNull('program')
            ->where('program', '!=', '')
            ->distinct()
            ->orderBy('program')
            ->pluck('program');

        $blocks = Student::whereNotNull('block')
            ->where('block', '!=', '')
            ->distinct()
            ->orderBy('block')
            ->pluck('block');

        return view('coordinator.grades.field-study', [
            'students'   => $students,
            'breakdowns' => $breakdowns,
            'totals'     => $totals,
            'pass'       => $pass,
            'programs'   => $programs,
            'blocks'     => $blocks,
            'search'     => $search,
            'program'    => $program,
            'block'      => $block,
            'sort'       => $sort,
            'passing'    => number_format($passing, 0),
        ]);
    }

    /** GET /coordinator/grades/field-study/{student}/form-photo */
    public function fieldStudyFormPhoto(Student $student)
    {
        $form = $student->fieldStudySchoolGrade;

        abort_if(! $form || empty($form->form_photo_path), 404);
        abort_unless(Storage::disk('local')->exists($form->form_photo_path), 404);

        return Storage::disk('local')->response($form->form_photo_path);
    }

    /*
    |--------------------------------------------------------------------------
    | Internship results (60% evaluators average + 40% activities)
    | UNCHANGED
    |--------------------------------------------------------------------------
    */

    /**
     * GET /coordinator/grades/internship
     * Filters: ?status=pending|passed|failed|completed  ?search=  ?block=
     *
     *  pending   = supervisor has not confirmed the evaluation yet
     *  passed    = confirmed, result passed, waiting for the coordinator
     *  failed    = confirmed, result failed
     *  completed = coordinator already passed the student
     *
     * Internship does not depend on Field Study: any student with an Internship
     * deployment is listed.
     *
     * View: coordinator.grades.internship.index
     */
    public function internship(Request $request)
    {
        $status = $request->query('status');
        $search = trim((string) $request->query('search', ''));
        $block  = $request->query('block');

        $students = Student::query()
            ->whereNull('archived_at')
            ->whereHas('deployments', fn ($d) => $d
                ->where('program', 'Internship')
                ->where('status', '!=', 'cancelled'))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%");
                });
            })
            ->when($block !== null && $block !== '', fn ($q) => $q->where('block', $block))
            ->when($status === 'pending', fn ($q) => $q
                ->whereNull('internship_completed_at')
                ->whereDoesntHave('evaluations', fn ($e) => $e->whereNotNull('confirmed_at')))
            ->when($status === 'passed', fn ($q) => $q
                ->whereNull('internship_completed_at')
                ->whereHas('evaluations', fn ($e) => $e
                    ->whereNotNull('confirmed_at')
                    ->where('result', Evaluation::RESULT_PASSED)))
            ->when($status === 'failed', fn ($q) => $q
                ->whereNull('internship_completed_at')
                ->whereHas('evaluations', fn ($e) => $e
                    ->whereNotNull('confirmed_at')
                    ->where('result', Evaluation::RESULT_FAILED)))
            ->when($status === 'completed', fn ($q) => $q->whereNotNull('internship_completed_at'))
            ->with(['internshipDeployment.partnerSchool', 'internshipDeployment.supervisor'])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(20)
            ->withQueryString();

        // Latest evaluation per student on this page (confirmed ones win).
        $evaluations = Evaluation::whereIn('student_id', $students->pluck('id'))
            ->orderByRaw('confirmed_at IS NULL')   // confirmed first
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->first());

        $rows = $students->getCollection()->map(function (Student $student) use ($evaluations) {
            $evaluation = $evaluations->get($student->id);

            return [
                'student'    => $student,
                'deployment' => $student->internshipDeployment,
                'evaluation' => $evaluation,
                'breakdown'  => $evaluation?->isConfirmed() ? $evaluation->breakdown() : null,
                'activities' => Activity::summaryFor($student, 'Internship'),
                'blocker'    => $student->internshipPassBlocker(),
            ];
        });

        $blocks = Student::whereNotNull('block')
            ->where('block', '!=', '')
            ->distinct()
            ->orderBy('block')
            ->pluck('block');

        return view('coordinator.grades.internship.index', [
            'students' => $students,   // paginator (for links)
            'rows'     => $rows,
            'blocks'   => $blocks,
            'status'   => $status,
            'search'   => $search,
            'block'    => $block,
        ]);
    }

    /**
     * GET /coordinator/grades/internship/{student}
     * Full result: supervisor scores, other evaluators with photos, activities,
     * final grade, Passed/Failed, and whether the coordinator can pass.
     *
     * The Pass button posts to the EXISTING route
     * coordinator.students.pass-internship (gated by the Student model).
     *
     * View: coordinator.grades.internship.show
     */
    public function internshipShow(Student $student)
    {
        abort_if($student->archived_at !== null, 404);

        abort_unless(
            $student->deployments()
                ->where('program', 'Internship')
                ->where('status', '!=', 'cancelled')
                ->exists(),
            404,
            'This student has no Internship deployment.'
        );

        // Confirmed evaluation first, otherwise the latest draft.
        $evaluation = Evaluation::with([
                'otherEvaluatorResults',
                'observationSchedule',
                'supervisor',
                'deployment.partnerSchool',
            ])
            ->where('student_id', $student->id)
            ->orderByRaw('confirmed_at IS NULL')
            ->orderByDesc('id')
            ->first();

        $blocker = $student->internshipPassBlocker();

        return view('coordinator.grades.internship.show', [
            'student'    => $student,
            'evaluation' => $evaluation,
            'breakdown'  => $evaluation?->breakdown(),
            'activities' => Activity::summaryFor($student, 'Internship'),
            'isFinal'    => $evaluation?->isConfirmed() ?? false,
            'results'    => $evaluation?->otherEvaluatorResults ?? collect(),
            'deployment' => $student->internshipDeployment()->with(['partnerSchool', 'supervisor'])->first(),
            'blocker'    => $blocker,
            'canPass'    => $blocker === null,
        ]);
    }
}
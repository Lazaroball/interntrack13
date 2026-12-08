<?php

namespace App\Http\Controllers\ProgramHead;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\Student;
use Illuminate\Http\Request;

/**
 * Read-only student list and profile for the Program Head.
 *
 * Every query starts from $head->studentsQuery(), so a head can never reach
 * a student outside their own programs. A student of another program
 * answers 404 (not 403), so their existence is not revealed.
 */
class ProgramHeadStudentController extends Controller
{
    /** The owner of the program list (a Program Head here; the Supervising Teacher version overrides this). */
    protected function head()
    {
        $head = auth()->user()->programHead;

        abort_unless($head, 403, 'No Program Head profile found for this account.');

        $head->loadMissing('programs');

        return $head;
    }

    /*
    |--------------------------------------------------------------------------
    | Index
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $head        = $this->head();
        $programList = $head->programList();
        $hasProgram  = ! empty($programList);

        $query = $head->studentsQuery()->with([
            'user',
            'deployment.partnerSchool',
            'deployment.supervisor',
        ]);

        // The search is wrapped in one closure so its OR conditions can never
        // escape the program scope.
        if ($request->filled('search')) {
            $search = trim($request->search);

            $query->where(function ($q) use ($search) {
                $q->where('students.student_number', 'like', "%{$search}%")
                    ->orWhere('students.reference_number', 'like', "%{$search}%")
                    ->orWhere('students.first_name', 'like', "%{$search}%")
                    ->orWhere('students.last_name', 'like', "%{$search}%")
                    ->orWhereRaw(
                        "CONCAT(students.first_name,' ',students.last_name) LIKE ?",
                        ["%{$search}%"]
                    );
            });
        }

        // Only this head's own programs are accepted as a filter value.
        if ($request->filled('program')
            && in_array(strtoupper(trim($request->program)), $programList, true)) {
            $query->where('students.program', strtoupper(trim($request->program)));
        }

        if ($request->filled('program_type')
            && in_array($request->program_type, ['Field Study', 'Internship'], true)) {
            $query->where('students.program_type', $request->program_type);
        }

        // "none" = students that still have no block.
        if ($request->query('block') === 'none') {
            $query->where(fn ($q) => $q->whereNull('students.block')->orWhere('students.block', ''));
        } elseif ($request->filled('block')) {
            $query->where('students.block', $request->block);
        }

        // Same rules as the coordinator: derived from supervisor_id / completed_at.
        if ($request->filled('deployment_status')) {
            match ($request->deployment_status) {
                'not_deployed'
                    => $query->whereDoesntHave('deployments'),

                'pending'
                    => $query->whereHas('deployments', fn ($d) => $d->whereNull('supervisor_id')),

                'deployed'
                    => $query->whereHas('deployments', fn ($d) => $d
                        ->whereNotNull('supervisor_id')
                        ->whereNull('completed_at')),

                'completed'
                    => $query->whereHas('deployments', fn ($d) => $d->whereNotNull('completed_at')),

                default => null,
            };
        }

        match ($request->get('sort', 'newest')) {
            'oldest'         => $query->oldest('students.created_at'),
            'alphabetical'   => $query->orderBy('students.last_name')->orderBy('students.first_name'),
            'student_number' => $query->orderBy('students.student_number'),
            default          => $query->latest('students.created_at'),
        };

        $students = $query->paginate(10)->withQueryString();

        $programs = $programList;

        // The blocks the admin created for these programs.
        $blockChoices = ProgramBlock::choices($programList);
        $blocks       = collect($blockChoices)->flatten()->unique()->sort()->values();

        $programTypes = ['Field Study', 'Internship'];

        $fieldStudyTarget = (int) config('ojt.required_hours.field_study');
        $internshipTarget = (int) config('ojt.required_hours.internship');

        $counts = [
            'total'       => $head->studentsQuery()->count(),
            'field_study' => $head->studentsQuery()->where('students.program_type', 'Field Study')->count(),
            'internship'  => $head->studentsQuery()->where('students.program_type', 'Internship')->count(),
            'deployed'    => $head->studentsQuery()->whereHas('deployments', fn ($d) => $d
                ->whereNotNull('supervisor_id')
                ->whereNull('completed_at')
            )->count(),
        ];

        return view('program-head.students.index', compact(
            'head',
            'hasProgram',
            'students',
            'programs',
            'programTypes',
            'blocks',
            'blockChoices',
            'counts',
            'fieldStudyTarget',
            'internshipTarget'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Show
    |--------------------------------------------------------------------------
    */

    public function show($studentId)
    {
        $head = $this->head();

        // Scoped lookup: another program's student is simply "not found".
        $student = $head->studentsQuery()->whereKey($studentId)->firstOrFail();

        $student->load([
            'user',
            'blockChanges.user',
            'deployments.partnerSchool',
            'deployments.supervisor',
            'internshipDeployment.partnerSchool',
            'internshipDeployment.supervisor',
            'fieldStudyGrades',
            'fieldStudySchoolGrade',
        ]);

        $isInternship = $student->is_internship_track;
        $stageName    = $isInternship ? 'Internship' : 'Field Study';
        $studentBlocks = ProgramBlock::choices([(string) $student->program])[(string) $student->program] ?? [];
        $passingGrade = (float) config('grading.passing_grade', 75);

        $fieldStudyTarget = (int) config('ojt.required_hours.field_study');
        $internshipTarget = (int) config('ojt.required_hours.internship');

        // ── Hours (current stage only) ──
        $hours   = (float) ($isInternship ? $student->internship_hours : $student->field_study_hours);
        $target  = $isInternship ? $internshipTarget : $fieldStudyTarget;
        $percent = Student::percent($hours, $target);

        // ── Deployments (current stage only) ──
        $stageDeployments = $student->deployments->where('program', $stageName)->sortBy('id')->values();
        $stageDep         = $stageDeployments->where('status', '!=', 'cancelled')->last();

        // ── Requirements ──
        $definitions = RequirementDefinition::active()
            ->forStage($stageName)
            ->appliesTo($student->id)
            ->orderByRaw("FIELD(phase, 'initial', 'ongoing')")
            ->orderBy('id')
            ->get();

        // Initial requirements: one file per definition.
        $submissions = Requirement::where('student_id', $student->id)
            ->whereNull('week_number')
            ->orderBy('id')
            ->get()
            ->keyBy('requirement_definition_id');

        // Ongoing files (per week / day), grouped by definition.
        $ongoingSubmissions = Requirement::where('student_id', $student->id)
            ->whereNotNull('week_number')
            ->get()
            ->groupBy('requirement_definition_id');

        $isInitialPhase = fn ($d) => in_array($d->phase, [null, '', 'initial'], true);

        $initial = $definitions->filter($isInitialPhase)->values();
        $ongoing = $definitions->where('phase', 'ongoing')->values();

        if ($isInternship) {
            $requirementTitle  = 'Internship Requirements';
            $requirementStatus = $student->internship_status_label;

            $requiredInitial = $initial->where('is_required', true);
            $approvedInitial = $requiredInitial
                ->filter(fn ($d) => optional($submissions->get($d->id))->status === 'approved')
                ->count();

            $requirementSummary = $requiredInitial->count() > 0
                ? [
                    'text' => $approvedInitial . '/' . $requiredInitial->count() . ' initial required approved',
                    'ok'   => $approvedInitial === $requiredInitial->count(),
                ]
                : null;

            $requirementGroups = [
                ['label' => 'Initial Requirements', 'type' => 'initial', 'defs' => $initial],
                ['label' => 'Ongoing Requirements', 'type' => 'ongoing', 'defs' => $ongoing],
            ];
        } else {
            $requirementTitle   = 'Field Study Requirements';
            $requirementStatus  = $student->field_study_status_label;
            $requirementSummary = null;

            $requirementGroups = [
                ['label' => 'Initial Requirements',    'type' => 'initial', 'defs' => $initial],
                ['label' => 'Field Study 1 · Ongoing', 'type' => 'ongoing', 'defs' => $ongoing->filter(fn ($d) => ($d->level ?? 1) === 1)->values()],
                ['label' => 'Field Study 2 · Ongoing', 'type' => 'ongoing', 'defs' => $ongoing->filter(fn ($d) => ($d->level ?? 1) === 2)->values()],
            ];
        }

        // ── Grades and completion progress (read-only, the model is the source) ──
        $gradeSummary = null;
        $checks       = [];
        $blocker      = null;
        $isCompleted  = false;
        $completedAt  = null;

        if ($isInternship) {
            $evaluation = $student->confirmedInternshipEvaluation();
            $activities = Activity::summaryFor($student, 'Internship');
            $evalPassed = $evaluation && $evaluation->result === 'passed';

            $requiredInitial = $initial->where('is_required', true);
            $approvedInitial = $requiredInitial
                ->filter(fn ($d) => optional($submissions->get($d->id))->status === 'approved')
                ->count();

            $deploymentApproved = (bool) ($student->internshipDeployment && $student->internshipDeployment->supervisor_id);
            $coordinatorPassed  = (bool) $student->internship_coordinator_passed_at;

            $gradeSummary = [
                'type'       => 'internship',
                'evaluation' => $evaluation,
                'activities' => $activities,
                'passed'     => $evalPassed,
            ];

            $checks = [
                [
                    'ok'    => $student->internship_status === 'accepted',
                    'label' => 'Initial Internship requirements accepted',
                    'note'  => $student->internship_status_label,
                ],
                [
                    'ok'    => $deploymentApproved || $coordinatorPassed,
                    'label' => 'Approved Internship deployment',
                    'note'  => $deploymentApproved
                                ? ($student->internshipDeployment->partnerSchool?->school_name ?? 'Deployed')
                                : ($coordinatorPassed ? 'Completed' : 'Not deployed yet'),
                ],
                [
                    'ok'    => $requiredInitial->every(fn ($d) => optional($submissions->get($d->id))->status === 'approved'),
                    'label' => 'All required initial documents approved',
                    'note'  => $requiredInitial->count() > 0
                                ? $approvedInitial . ' of ' . $requiredInitial->count()
                                : 'None required',
                ],
                [
                    'ok'    => (bool) $evaluation,
                    'label' => 'Final evaluation confirmed',
                    'note'  => $evaluation && $evaluation->confirmed_at
                                ? 'Confirmed ' . $evaluation->confirmed_at->format('M d, Y')
                                : 'Not confirmed yet',
                ],
                [
                    'ok'    => $activities['checked'] > 0 && $activities['required_done'],
                    'label' => 'Internship activities graded',
                    'note'  => $activities['total'] > 0
                                ? $activities['checked'] . ' of ' . $activities['total'] . ' graded'
                                : 'None scheduled',
                ],
                [
                    'ok'    => $evalPassed,
                    'label' => 'Final grade',
                    'note'  => $evaluation ? number_format((float) $evaluation->final_grade, 2) : '—',
                ],
                [
                    'ok'    => Student::reached($student->internship_hours, $internshipTarget),
                    'label' => 'Internship hours',
                    'note'  => Student::hm($student->internship_hours) . ' of ' . $internshipTarget . ' hrs',
                ],
            ];

            $isCompleted = (bool) $student->internship_completed_at;
            $completedAt = $student->internship_completed_at;
            $blocker     = $isCompleted ? null : $student->internshipPassBlocker();
        } else {
            $fs1   = $student->fieldStudyBreakdown(1);
            $fs2   = $student->fieldStudyBreakdown(2);
            $total = Student::fieldStudyTotalFrom($fs1['final_grade'] ?? null, $fs2['final_grade'] ?? null);

            $gradeSummary = [
                'type'  => 'field_study',
                'fs1'   => $fs1,
                'fs2'   => $fs2,
                'total' => $total,
            ];

            $activeDeployment = $stageDep && $stageDep->supervisor_id && ! $stageDep->completed_at;
            $hoursMet         = Student::reached($student->field_study_hours, $fieldStudyTarget);

            $ongoingSubs = $ongoing->flatMap(fn ($d) => $ongoingSubmissions->get($d->id, collect()));
            $waiting     = $ongoingSubs->whereIn('status', ['pending', 'resubmitted', 'rejected'])->count();
            $approved    = $ongoingSubs->where('status', 'approved')->count();

            $requirementsMet = $ongoing->where('is_required', true)->isEmpty()
                || ($ongoingSubs->isNotEmpty() && $waiting === 0);

            $form = $student->fieldStudySchoolGrade;

            $checks = [
                [
                    'ok'    => (bool) $activeDeployment,
                    'label' => 'Field Study deployment',
                    'note'  => $activeDeployment
                                ? ($stageDep->partnerSchool?->school_name ?? 'Deployed')
                                : 'Not deployed yet',
                ],
                [
                    'ok'    => $hoursMet,
                    'label' => 'Field Study hours',
                    'note'  => Student::hm($student->field_study_hours) . ' of ' . $fieldStudyTarget . ' hrs',
                ],
                [
                    'ok'    => $requirementsMet,
                    'label' => 'Ongoing documents approved',
                    'note'  => $ongoingSubs->isEmpty()
                                ? ($ongoing->where('is_required', true)->isEmpty() ? 'None required' : 'Nothing submitted yet')
                                : $approved . ' approved · ' . $waiting . ' still open',
                ],
                [
                    'ok'    => (bool) $fs2,
                    'label' => 'Field Study activities graded',
                    'note'  => $fs2 ? number_format($fs2['activities'], 2) : 'Not graded',
                ],
                [
                    'ok'    => (bool) ($form && $form->isComplete() && $form->isConfirmed()),
                    'label' => 'School grading form submitted and confirmed',
                    'note'  => (! $form || ! $form->submitted_at)
                                ? 'Not submitted'
                                : ($form->isConfirmed()
                                    ? 'Total Points ' . number_format((float) $form->school_grade, 2)
                                    : 'Waiting for the coordinator'),
                ],
                [
                    'ok'    => $total['grade'] !== null && $total['grade'] >= $passingGrade,
                    'label' => 'Final grade ' . number_format($passingGrade, 0) . ' or higher',
                    'note'  => $total['grade'] !== null ? number_format($total['grade'], 2) : '—',
                ],
            ];

            $isCompleted = (bool) $student->field_study_completed_at;
            $completedAt = $student->field_study_completed_at;
            $blocker     = $isCompleted ? null : $student->fieldStudyPassBlocker(2);
        }

        return view('program-head.students.show', compact(
            'head',
            'student',
            'studentBlocks',
            'isInternship',
            'stageName',
            'passingGrade',
            'hours',
            'target',
            'percent',
            'stageDeployments',
            'submissions',
            'ongoingSubmissions',
            'requirementTitle',
            'requirementStatus',
            'requirementSummary',
            'requirementGroups',
            'gradeSummary',
            'checks',
            'blocker',
            'isCompleted',
            'completedAt'
        ));
    }
}
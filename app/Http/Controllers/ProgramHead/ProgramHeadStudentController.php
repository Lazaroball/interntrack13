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
        $query->completion($request->input('completion'));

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

    /** Which navbar and actions the shared student page uses. */
    protected function profileRole(): string
    {
        return 'program-head';
    }

    public function show($studentId)
    {
        $head = $this->head();

        // Scoped lookup: another program's student is simply "not found".
        $student = $head->studentsQuery()->whereKey($studentId)->firstOrFail();

        $student->load('blockChanges.user');

        $studentBlocks = ProgramBlock::choices([(string) $student->program])[(string) $student->program] ?? [];

        return view('students.profile', \App\Support\StudentProfileData::for($student) + [
            'role'          => $this->profileRole(),
            'studentBlocks' => $studentBlocks,
        ]);
    }
}

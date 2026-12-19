<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProgramBlock;
use App\Models\Student;
use App\Services\BlockMoveService;
use Illuminate\Http\Request;

/** Admin: change the block of any student, even after acceptance (reason required then). */
class StudentBlockController extends Controller
{
    public function __construct(private BlockMoveService $moves) {}

    public function index(Request $request)
    {
        $search   = trim((string) $request->query('search', ''));
        $program  = strtoupper(trim((string) $request->query('program', '')));
        $block    = trim((string) $request->query('block', ''));
        $choices  = ProgramBlock::choices();

        $students = Student::query()
            ->when($program !== '', fn ($q) => $q->where('program', $program))
            ->when($block === '__none', fn ($q) => $q->where(fn ($w) => $w->whereNull('block')->orWhere('block', '')))
            ->when($block !== '' && $block !== '__none', fn ($q) => $q->where('block', strtoupper($block)))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('student_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            }))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(15)->withQueryString();

        return view('admin.student-blocks.index', [
            'students' => $students,
            'search'   => $search,
            'choices'  => $choices,
            'program'  => $program,
            'block'    => $block,
            // Programs that have students or blocks, and the block names for the Block filter.
            'programs' => Student::query()->whereNotNull('program')->where('program', '!=', '')->distinct()->orderBy('program')->pluck('program')
                ->merge(array_keys($choices))->unique()->sort()->values()->all(),
            'blockFilter' => $program !== ''
                ? ($choices[$program] ?? [])
                : collect($choices)->flatten()->unique()->sort(SORT_NATURAL)->values()->all(),
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'block'  => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $changed = $this->moves->move($student, $data['block'], auth()->user(), $data['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['block' => $e->getMessage()]);
        }

        return back()->with('success', $changed
            ? "{$student->student_number} is now in Block " . strtoupper(trim($data['block'])) . '.'
            : 'The student is already in that block.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProgramBlock;
use App\Models\ProgramHead;
use App\Support\Notices;
use Illuminate\Http\Request;

/** Admin: how many blocks each program has. Separate from managing users. */
class BlockController extends Controller
{
    public function index()
    {
        $blocks = ProgramBlock::query()->get()->groupBy('program');

        $groups = collect(ProgramHead::catalog(array_keys($blocks->all())))->map(fn ($g) => [
            'label'    => $g['label'],
            'programs' => collect($g['programs'])->map(function ($p) use ($blocks) {
                $names = ($blocks[$p['value']] ?? collect())->pluck('name')->all();
                usort($names, 'strnatcasecmp');

                return $p + [
                    'names'    => $names,
                    'students' => collect($names)->mapWithKeys(fn ($n) => [$n => ProgramBlock::studentsIn($p['value'], $n)->count()])->all(),
                ];
            })->all(),
        ])->all();

        return view('admin.blocks.index', ['groups' => $groups]);
    }

    public function update(Request $request)
    {
        $program = \App\Models\Program::normalizeCode((string) $request->input('program'));

        abort_unless(in_array($program, ProgramHead::allPrograms(ProgramBlock::query()->pluck('program')->all()), true), 404);

        $data = $request->validate([
            'count' => ['required', 'integer', 'min:0', 'max:' . ProgramBlock::MAX_BLOCKS],
        ], [
            'count.*' => 'Number of blocks must be a whole number from 0 to ' . ProgramBlock::MAX_BLOCKS . '.',
        ]);

        $before = ProgramBlock::where('program', $program)->pluck('name')->all();
        $names  = ProgramBlock::namesForCount($program, (int) $data['count']);

        if ($stuck = ProgramBlock::removalsWithStudents($program, $names)) {
            return back()->with('error', "{$program}: Block " . implode(', ', $stuck) . ' still has students, so it cannot be removed.');
        }

        ProgramBlock::syncProgram($program, $names);

        usort($before, 'strnatcasecmp');

        if ($before !== $names) {
            Notices::programHeads($program, 'head.blocks_changed', [
                'program' => $program,
                'blocks'  => implode(', ', $names) ?: 'none',
            ], route('program-head.students.index'));
        }

        return back()->with('success', "{$program} now has " . count($names) . ' block' . (count($names) === 1 ? '' : 's') . '.');
    }
}

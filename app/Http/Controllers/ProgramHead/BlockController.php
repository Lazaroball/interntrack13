<?php

namespace App\Http\Controllers\ProgramHead;

use App\Http\Controllers\Controller;
use App\Models\BlockCourseCode;
use App\Models\ProgramBlock;
use App\Models\Student;
use App\Models\SupervisingTeacher;
use App\Support\Notices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Program Head: how many blocks each of his programs has, and the course code of every block and stage. */
class BlockController extends Controller
{
    public function index()
    {
        $programs = $this->programs();
        $blocks   = ProgramBlock::with('courseCodes')->whereIn('program', $programs)->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->name, $b->name))
            ->groupBy('program');

        $data = collect($programs)->map(fn ($p) => [
            'program' => $p,
            'blocks'  => ($blocks[$p] ?? collect())->map(fn ($b) => [
                'id'       => $b->id,
                'name'     => $b->name,
                'students' => ProgramBlock::studentsIn($p, $b->name)->count(),
                'codes'    => $b->courseCodes->pluck('course_code', 'stage_key')->all(),
            ])->values()->all(),
        ])->all();

        return view('program-head.blocks.index', ['programs' => $data, 'stages' => ProgramBlock::stages()]);
    }

    public function count(Request $request, string $program)
    {
        $program = $this->own($program);

        $data = $request->validate([
            'count' => ['required', 'integer', 'min:0', 'max:' . ProgramBlock::MAX_BLOCKS],
        ], ['count.*' => 'Number of blocks must be a whole number from 0 to ' . ProgramBlock::MAX_BLOCKS . '.']);

        $names = ProgramBlock::namesForCount($program, (int) $data['count']);

        if ($stuck = ProgramBlock::removalsWithStudents($program, $names)) {
            return back()->with('error', "{$program}: Block " . implode(', ', $stuck) . ' still has students, so it cannot be removed.');
        }

        ProgramBlock::syncProgram($program, $names);

        return back()->with('success', "{$program} now has " . count($names) . ' block(s).');
    }

    public function codes(Request $request, string $program)
    {
        $program = $this->own($program);
        $blocks  = ProgramBlock::where('program', $program)->get()->keyBy('id');
        $stages  = array_keys(ProgramBlock::stages());
        $entries = [];

        foreach ((array) $request->input('codes', []) as $blockId => $byStage) {
            $block = $blocks->get((int) $blockId);

            abort_unless($block, 404);

            foreach ((array) $byStage as $stage => $code) {
                abort_unless(in_array($stage, $stages, true), 404);

                $code = strtoupper(trim((string) $code));

                if ($code !== '' && ! preg_match('/^[A-Z0-9\-]{1,20}$/', $code)) {
                    throw ValidationException::withMessages(['codes' => "Course code {$code} can only use letters, numbers and dashes, up to 20 characters."]);
                }

                $entries[$block->id . '|' . $stage] = [$block->id, $stage, $code === '' ? null : $code];
            }
        }

        $seen = [];

        foreach ($entries as [$blockId, $stage, $code]) {
            if ($code === null) {
                continue;
            }

            if (isset($seen[$code])) {
                throw ValidationException::withMessages(['codes' => "Course code {$code} is used twice. Each block and stage needs its own code."]);
            }

            $seen[$code] = true;

            // Used by a slot that is not part of this save? (A swap inside one save is fine.)
            $elsewhere = BlockCourseCode::where('course_code', $code)->get()
                ->contains(fn ($row) => ! isset($entries[$row->program_block_id . '|' . $row->stage_key]));

            if ($elsewhere) {
                throw ValidationException::withMessages(['codes' => "Course code {$code} is already used by another block or stage."]);
            }
        }

        $old = BlockCourseCode::whereIn('program_block_id', $blocks->keys())->get()
            ->mapWithKeys(fn ($c) => [$c->program_block_id . '|' . $c->stage_key => $c->course_code]);

        DB::transaction(function () use ($entries) {
            foreach ($entries as [$blockId, $stage]) {
                BlockCourseCode::where(['program_block_id' => $blockId, 'stage_key' => $stage])->delete();
            }

            foreach ($entries as [$blockId, $stage, $code]) {
                if ($code !== null) {
                    BlockCourseCode::create(['program_block_id' => $blockId, 'stage_key' => $stage, 'course_code' => $code]);
                }
            }
        });

        $changed = false;

        foreach ($entries as $key => [$blockId, $stage, $code]) {
            if ($code === null || ($old[$key] ?? null) === $code) {
                continue;
            }

            $changed = true;
            $block   = $blocks->get($blockId);

            // Students of that block whose current stage is this one get the new code.
            Student::where('program', $program)->where('block', $block->name)->get()
                ->filter(fn ($s) => $s->currentStageKey() === $stage)
                ->each(fn ($s) => Notices::student($s, 'student.code_assigned', [
                    'stage'   => ProgramBlock::stages()[$stage] ?? $stage,
                    'code'    => $code,
                    'program' => $program,
                    'block'   => $block->name,
                ], route('student.notifications')));
        }

        if ($changed) {
            Notices::supervisingTeachers($program, 'teacher.codes_changed', ['programs' => $program],
                route('supervising-teacher.students.index'));
        }

        return back()->with('success', "Course codes of {$program} saved.");
    }

    private function programs(): array
    {
        return auth()->user()->programHead?->programList() ?? [];
    }

    private function own(string $program): string
    {
        $program = strtoupper(trim($program));

        abort_unless(in_array($program, $this->programs(), true), 403);

        return $program;
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin > Programs: add a program, rename it, set its group heading, switch it on or off. */
class ProgramController extends Controller
{
    public function index()
    {
        $programs = Program::orderBy('sort_order')->orderBy('id')->get();

        return view('admin.programs.index', [
            'programs' => $programs,
            'usage'    => $programs->mapWithKeys(fn ($p) => [$p->id => $p->usage()]),
            'groups'   => $programs->pluck('group_label')->filter()->unique()->values(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['code' => Program::normalizeCode($request->input('code'))]);

        $data = $request->validate([
            'code'        => ['required', 'string', 'max:100', 'regex:/^[A-Z0-9][A-Z0-9 \-]*$/', Rule::unique('programs', 'code')],
            'name'        => ['required', 'string', 'max:100'],
            'group_label' => ['nullable', 'string', 'max:100'],
        ], [
            'code.regex'  => 'The code may only have letters, numbers, spaces and dashes. It is what the "Course" column of the student list must say.',
            'code.unique' => 'That program code already exists.',
        ]);

        $program = Program::create([
            'code'        => $data['code'],
            'name'        => trim($data['name']),
            'group_label' => filled($data['group_label'] ?? null) ? trim($data['group_label']) : null,
            'is_active'   => true,
            'sort_order'  => (int) Program::max('sort_order') + 1,
        ]);

        ActivityLog::record('create', 'program', "Program {$program->code} added.");

        return back()->with('success', "Program {$program->code} added. It now shows when you create or edit a Program Head or Supervising Teacher.");
    }

    public function update(Request $request, Program $program)
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100'],
            'group_label' => ['nullable', 'string', 'max:100'],
            'is_active'   => ['nullable', 'boolean'],
        ]);

        $program->update([
            'name'        => trim($data['name']),
            'group_label' => filled($data['group_label'] ?? null) ? trim($data['group_label']) : null,
            'is_active'   => $request->boolean('is_active'),
        ]);

        ActivityLog::record('update', 'program', "Program {$program->code} updated (" . ($program->is_active ? 'on' : 'off') . ').');

        return back()->with('success', "Program {$program->code} saved.");
    }

    public function destroy(Program $program)
    {
        if ($program->inUse()) {
            return back()->with('error', "Program {$program->code} is in use, so it cannot be deleted. Switch it off instead.");
        }

        $program->delete();
        ActivityLog::record('delete', 'program', "Program {$program->code} deleted.");

        return back()->with('success', "Program {$program->code} deleted.");
    }
}

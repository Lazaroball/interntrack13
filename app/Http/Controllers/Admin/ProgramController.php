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
        // The code is made from the name (same format as students.program) and is never typed by the admin.
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100'],
            'group_label' => ['nullable', 'string', 'max:100'],
        ]);

        $code = Program::normalizeCode($data['name']);

        if (! preg_match('/^[A-Z0-9][A-Z0-9 \-]*$/', $code)) {
            return back()->withInput()->withErrors(['name' => 'Use only letters, numbers, spaces and dashes in the program name.']);
        }

        if (Program::where('code', $code)->exists()) {
            return back()->withInput()->withErrors(['name' => 'That program already exists.']);
        }

        $program = Program::create([
            'code'        => $code,
            'name'        => $data['name'],
            'group_label' => filled($data['group_label'] ?? null) ? trim($data['group_label']) : null,
            'is_active'   => true,
            'sort_order'  => (int) Program::max('sort_order') + 1,
        ]);

        ActivityLog::record('create', 'program', "Program {$program->name} added.");

        return back()->with('success', "Program {$program->name} added. It now shows when you create or edit a Program Head or Supervising Teacher.");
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

        ActivityLog::record('update', 'program', "Program {$program->name} updated (" . ($program->is_active ? 'on' : 'off') . ').');

        return back()->with('success', "Program {$program->name} saved.");
    }

    public function destroy(Program $program)
    {
        if ($program->inUse()) {
            return back()->with('error', "Program {$program->name} is in use, so it cannot be deleted. Switch it off instead.");
        }

        $program->delete();
        ActivityLog::record('delete', 'program', "Program {$program->name} deleted.");

        return back()->with('success', "Program {$program->name} deleted.");
    }
}

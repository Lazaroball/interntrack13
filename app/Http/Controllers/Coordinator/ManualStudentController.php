<?php

namespace App\Http\Controllers\Coordinator;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\ProgramBlock;
use App\Models\TermSetting;
use App\Services\StudentImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The Coordinator adds one student by hand. Same rules and same login as the Excel import. */
class ManualStudentController extends Controller
{
    public function create()
    {
        return view('coordinator.students.add', [
            'choices' => ProgramBlock::choices(),
            'stage'   => TermSetting::stage(),
        ]);
    }

    public function store(Request $request)
    {
        $choices = ProgramBlock::choices();

        $data = $request->validate([
            'student_id' => ['required', 'string', 'max:30'],
            'last_name'  => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle'     => ['nullable', 'string', 'max:20'],
            'sex'        => ['nullable', Rule::in(['Male', 'Female'])],
            'program'    => ['required', Rule::in(array_keys($choices))],
            'block'      => ['required', 'string', Rule::in($choices[$request->input('program')] ?? [])],
        ], [
            'program.required' => 'Choose the program.',
            'program.in'       => 'Choose one of the programs that has blocks.',
            'block.required'   => 'Choose the block.',
            'block.in'         => 'Choose a block of that program.',
        ]);

        $result = (new StudentImportService())->addOne($data, $data['program'], $data['block']);

        if (! in_array($result['outcome'], ['success', 'moved', 'restored'], true)) {
            $why = match ($result['outcome']) {
                'duplicate' => "A student with Student Id {$result['username']} already exists.",
                default     => $result['message'] ?? 'The student could not be added.',
            };

            return back()->withInput()->withErrors(['student_id' => $why]);
        }

        ActivityLogger::log(
            'Created',
            'Students',
            "Added student {$result['username']} ({$data['last_name']}, {$data['first_name']}) to {$data['program']} Block {$data['block']} by hand."
        );

        return redirect()
            ->route('coordinator.students.add')
            ->with('success', $result['message'] ?: 'Student added.')
            ->with('credentials', [
                'name'     => trim($data['last_name'] . ', ' . $data['first_name']),
                'username' => $result['username'],
                'password' => $result['password'],
            ]);
    }
}

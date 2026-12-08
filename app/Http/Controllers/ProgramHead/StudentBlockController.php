<?php

namespace App\Http\Controllers\ProgramHead;

use App\Http\Controllers\Controller;
use App\Services\BlockMoveService;
use Illuminate\Http\Request;

/** The Program Head moves students between blocks of the same program until they are accepted. */
class StudentBlockController extends Controller
{
    public function __construct(private BlockMoveService $moves) {}

    private function head()
    {
        $head = auth()->user()->programHead;

        abort_unless($head, 403, 'No Program Head profile found for this account.');

        $head->loadMissing('programs');

        return $head;
    }

    public function update(Request $request, $studentId)
    {
        $data = $request->validate(['block' => ['required', 'string', 'max:20']]);

        // Another program's student is "not found".
        $student = $this->head()->studentsQuery()->whereKey($studentId)->firstOrFail();

        try {
            $changed = $this->moves->move($student, $data['block'], auth()->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $changed
            ? "{$student->student_number} is now in Block " . strtoupper(trim($data['block'])) . '.'
            : 'The student is already in that block.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'block'      => ['required', 'string', 'max:20'],
            'students'   => ['required', 'array', 'min:1', 'max:500'],
            'students.*' => ['integer'],
        ], [
            'students.required' => 'Tick at least one student first.',
            'block.required'    => 'Choose the block to move them to.',
        ]);

        $students = $this->head()->studentsQuery()->whereIn('students.id', $data['students'])->get();

        [$moved, $errors] = $this->moves->moveMany($students, $data['block'], auth()->user());

        $message = "{$moved} student(s) moved to Block " . strtoupper(trim($data['block'])) . '.';

        $redirect = back()->with($moved > 0 ? 'success' : 'error', $moved > 0 ? $message : 'No student was moved.');

        return $errors ? $redirect->with('blockErrors', array_slice($errors, 0, 20)) : $redirect;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Import;
use App\Models\ProgramBlock;
use App\Models\Student;
use App\Services\LateEnrolleeAccountService;
use Illuminate\Http\Request;

class LateEnrolleeController extends Controller
{
    public function __construct(private LateEnrolleeAccountService $accounts) {}

    /** @return array{0: string, 1: ?array} [route prefix, allowed codes or null] */
    private function scope(): array
    {
        $user = auth()->user();

        if ($user->role === 'program_head') {
            $head = $user->programHead?->load('programs');

            return ['program-head', $head ? $head->programList() : []];
        }

        return ['coordinator', null];
    }

    public function index()
    {
        [$prefix, $codes] = $this->scope();

        $courses = collect(config('courses.list'))
            ->when($codes !== null, fn ($c) => $c->filter(
                fn ($x) => in_array(strtok($x, '-'), array_map('strtoupper', $codes), true)
            ))
            ->values();

       // index(): the list of recent late enrollees filters by program
$recent = Student::where('is_late_enrollee', true)
    ->when($codes !== null, fn ($q) => $q->whereIn('program', $codes))
    ->latest('id')->limit(15)->get();

        $imports = Import::where('imported_by', auth()->id())->latest()->limit(8)->get();

        $choices = ProgramBlock::choices($codes);

        return view('late-enrollees.index', compact('prefix', 'codes', 'courses', 'recent', 'imports', 'choices'));
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $h = fopen('php://output', 'w');
            fputcsv($h, ['Student Id', 'Last name', 'First Name', 'Mi', 'Course', 'Year', 'Sex Of birth']);
            fputcsv($h, ['20231168', 'COSTALES', 'HARVEY LANCE', 'G', 'BPE', '3', 'MALE']);
            fclose($h);
        }, 'late_enrollees_template.csv', ['Content-Type' => 'text/csv']);
    }

    public function upload(Request $request)
    {
        [$prefix, $codes] = $this->scope();

        if ($codes !== null && $codes === []) {
            return back()->withErrors(['file' => 'No program (course code) is assigned to your account.']);
        }

        $choices = ProgramBlock::choices($codes);

        $request->validate([
            'file'    => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'program' => ['required', \Illuminate\Validation\Rule::in(array_keys($choices))],
            'block'   => ['required', 'string', \Illuminate\Validation\Rule::in($choices[$request->input('program')] ?? [])],
        ], [
            'program.required' => 'Choose the program before uploading.',
            'block.required'   => 'Choose the block before uploading.',
            'block.in'         => 'Choose a block of that program.',
        ]);

        $file   = $request->file('file');
        $result = $this->accounts->readRows($file->getRealPath());

        if ($result['missing']) {
            return back()->withErrors(['file' => 'Missing column(s): ' . implode(', ', $result['missing'])
                . '. Download the template to see the expected headers.']);
        }

        $sum    = ['total' => 0, 'created' => 0, 'duplicate' => 0, 'archived' => 0, 'invalid' => 0, 'failed' => 0];
        $errors = [];

        foreach ($result['rows'] as $row) {
            $sum['total']++;
            $r = $this->accounts->process($row, $codes, $request->input('block'), $request->input('program'));
            $sum[$r['status']]++;

            if ($r['status'] !== 'created') {
                $errors[] = "Row {$row['_row']}: {$r['message']}";
            }
        }

        Import::create([
            'file_name'          => 'Late enrollees – ' . $file->getClientOriginalName(),
            'imported_by'        => auth()->id(),
            'total_records'      => $sum['total'],
            'successful_records' => $sum['created'],
            'failed_records'     => $sum['invalid'] + $sum['failed'] + $sum['archived'],
            'duplicate_records'  => $sum['duplicate'],
        ]);

        return redirect()->route("{$prefix}.late-enrollees.index")
            ->with('success', "{$sum['created']} account(s) created.")
            ->with('summary', $sum)
            ->with('rowErrors', $errors);
    }

    public function store(Request $request)
    {
        [$prefix, $codes] = $this->scope();

        if ($codes !== null && $codes === []) {
            return back()->withErrors(['student_number' => 'No program (course code) is assigned to your account.']);
        }

        $data = $request->validate([
            'student_number' => ['required', 'string', 'max:20'],
            'last_name'      => ['required', 'string', 'max:255'],
            'first_name'     => ['required', 'string', 'max:255'],
            'middle_name'    => ['nullable', 'string', 'max:255'],
            'course'         => ['required', 'string', 'max:20'],
            'block'          => ['required', 'string', 'max:20'],
            'gender'         => ['required', 'in:Male,Female'],
        ]);

        $r = $this->accounts->process($data, $codes, $data['block']);

        if ($r['status'] !== 'created') {
            return back()->withInput()->withErrors(['student_number' => $r['message']]);
        }

        return redirect()->route("{$prefix}.late-enrollees.index")
            ->with('success', "Account created. Username: {$r['student']->student_number} · Password: {$r['password']}");
    }
}
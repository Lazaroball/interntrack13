<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Import;
use App\Services\StudentImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Shared by the Coordinator and the Program Head: upload -> check (dry run) -> confirm. */
trait HandlesStudentImport
{
    abstract protected function importContext(): array;

    /** null = every course. An array limits the import to those course codes. */
    abstract protected function allowedCourses(): ?array;

    protected function importsQuery()
    {
        return Import::query();
    }

    public function index()
    {
        $imports         = $this->importsQuery()->latest()->paginate(10);
        $totalRecords    = $this->importsQuery()->sum('total_records');
        $totalSuccessful = $this->importsQuery()->sum('successful_records');
        $totalFailed     = $this->importsQuery()->sum('failed_records');
        $ctx             = $this->importContext();

        return view('coordinator.students.import', compact(
            'imports', 'totalRecords', 'totalSuccessful', 'totalFailed', 'ctx'
        ));
    }

    /** Step 1: store the file and show what WOULD happen. Nothing is saved yet. */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $allowed = $this->allowedCourses();

        if ($allowed !== null && $allowed === []) {
            return back()->withErrors(['file' => 'No program is assigned to your account yet.']);
        }

        $file = $request->file('file');
        $path = $file->store('imports', 'local');

        try {
            $summary = (new StudentImportService())->preview(Storage::disk('local')->path($path), $allowed);
        } catch (RuntimeException $e) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            report($e);

            return back()->withErrors(['file' => 'The file could not be read. Please check that it is a valid Excel or CSV file.']);
        }

        return view('coordinator.students.mapping', [
            'ctx'              => $this->importContext(),
            'summary'          => $summary,
            'filePath'         => $path,
            'originalFileName' => $file->getClientOriginalName(),
        ]);
    }

    /** Step 2: the person confirmed. Import for real. */
    public function process(Request $request)
    {
        $data = $request->validate([
            'file_path'          => ['required', 'string', 'regex:#^imports/[A-Za-z0-9._-]+\.(xlsx|xls|csv)$#i'],
            'original_file_name' => ['required', 'string', 'max:255'],
        ]);

        $ctx  = $this->importContext();
        $disk = Storage::disk('local');

        if (! $disk->exists($data['file_path'])) {
            return redirect()->route($ctx['indexRoute'])
                ->withErrors(['file' => 'That upload expired. Please upload the file again.']);
        }

        try {
            $result = (new StudentImportService())->import(
                $disk->path($data['file_path']),
                auth()->id(),
                $data['original_file_name'],
                $this->allowedCourses()
            );
        } catch (RuntimeException $e) {
            return redirect()->route($ctx['indexRoute'])->withErrors(['file' => $e->getMessage()]);
        } finally {
            $disk->delete($data['file_path']);
        }

        unset($result['rows']);

        $parts = [];

        if ($result['success'] > 0)  { $parts[] = "{$result['success']} new student account(s) created."; }
        if ($result['moved'] > 0)    { $parts[] = "{$result['moved']} existing student(s) moved to Internship. Their password was reset to the default and they must change it at the next login."; }
        if ($result['restored'] > 0) { $parts[] = "{$result['restored']} finished Field Study account(s) reactivated for Internship. Their password was reset to the default and they must change it at the next login."; }
        if ($result['held'] > 0)     { $parts[] = "{$result['held']} still in Field Study (not moved)."; }
        if ($result['archived'] > 0) { $parts[] = "{$result['archived']} archived record(s) skipped."; }

        if (! $parts) {
            $parts[] = $result['failed'] > 0
                ? 'Nothing was imported. Check the errors below.'
                : "No new students. {$result['duplicate']} duplicate row(s) skipped.";
        }

        return redirect()
            ->route($ctx['indexRoute'])
            ->with('success', implode(' ', $parts))
            ->with('importSummary', $result);
    }

    public function downloadTemplate()
    {
        $columns = ['Student Id', 'Last name', 'First Name', 'Mi', 'Course', 'Year', 'Sex Of birth'];

        $samples = [
            ['20231168', 'COSTALES',   'HARVEY LANCE', 'G', 'BPED', '3', 'M'],
            ['20221045', 'DE LA CRUZ', 'JUAN',         'P', 'BPED', '4', 'M'],
        ];

        return response()->streamDownload(function () use ($columns, $samples) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);
            foreach ($samples as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'student_master_list_template.csv', ['Content-Type' => 'text/csv']);
    }
}
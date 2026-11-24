<?php

namespace App\Http\Controllers\ProgramHead;

use App\Http\Controllers\Concerns\HandlesStudentImport;
use App\Http\Controllers\Controller;
use App\Models\Import;

class ProgramHeadImportController extends Controller
{
    use HandlesStudentImport;

    /** A Program Head can only import students of their own course codes. */
    protected function allowedCourses(): ?array
    {
        return auth()->user()->programHead?->courseCodeList() ?? [];
    }

    /** ...and only sees their own import history. */
    protected function importsQuery()
    {
        return Import::where('imported_by', auth()->id());
    }

    protected function importContext(): array
    {
        return [
            'role'          => 'Program Head',
            'navbar'        => 'program-head.partials.navbar', // change if your partial has another name
            'homeRoute'     => route('program-head.dashboard'),
            'uploadRoute'   => route('program-head.students.import.upload'),
            'processRoute'  => route('program-head.students.import.process'),
            'templateRoute' => route('program-head.students.import.template'),
            'indexRoute'    => 'program-head.students.import',
        ];
    }
}
<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Concerns\HandlesStudentImport;
use App\Http\Controllers\Controller;

class StudentImportController extends Controller
{
    use HandlesStudentImport;

    protected function allowedCourses(): ?array
    {
        return null; // the coordinator imports every course
    }

    protected function importContext(): array
    {
        return [
            'role'          => 'Coordinator',
            'navbar'        => 'coordinator.partials.navbar',
            'homeRoute'     => route('coordinator.dashboard'),
            'uploadRoute'   => route('coordinator.students.import.upload'),
            'processRoute'  => route('coordinator.students.import.process'),
            'templateRoute' => route('coordinator.students.import.template'),
            'indexRoute'    => 'coordinator.students.import',
        ];
    }
}
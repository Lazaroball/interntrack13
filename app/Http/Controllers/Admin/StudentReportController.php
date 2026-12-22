<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Coordinator\StudentReportController as CoordinatorStudentReportController;

/** The Coordinator's Student Reports (with the Daily Time Records), for the Admin. */
class StudentReportController extends CoordinatorStudentReportController
{
    protected function ctx(): array
    {
        return ['rp' => 'admin', 'navbar' => 'admin.partials.nav', 'roleLabel' => 'Super Admin'];
    }
}

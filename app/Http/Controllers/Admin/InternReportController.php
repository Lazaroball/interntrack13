<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Coordinator\InternReportController as CoordinatorInternReportController;

/** The Coordinator's InternTrack Reports (CHED lists and annexes), for the Admin. */
class InternReportController extends CoordinatorInternReportController
{
    protected function ctx(): array
    {
        return ['rp' => 'admin', 'navbar' => 'admin.partials.nav', 'roleLabel' => 'Super Admin'];
    }
}

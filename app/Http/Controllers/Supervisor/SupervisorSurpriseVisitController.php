<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** The list now lives in the Reports page (Surprise Visits tab). Old links keep working. */
class SupervisorSurpriseVisitController extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route('supervisor.reports.index', [
            'tab'  => 'visits',
            'show' => $request->query('status') === 'all' ? 'all' : 'open',
        ]);
    }
}
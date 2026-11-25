<?php

namespace App\Http\Controllers\ProgramHead;

use App\Http\Controllers\Controller;
use App\Models\Import;

class ProgramHeadDashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $head = $user->programHead;

        if ($head) {
            $head->load('courseCodes');
        }

        $codes      = $head ? $head->courseCodeList() : [];
        $hasProgram = ! empty($codes);

        // Shown in the page header (the view still reads $courseCode).
        $courseCode = implode(', ', $codes);

        $counts = [
            'total'       => 0,
            'registered'  => 0,
            'pending'     => 0,
            'field_study' => 0,
            'internship'  => 0,
            'completed'   => 0,
            'deployed'    => 0,
        ];

        if ($hasProgram) {
            $scope = fn () => $head->studentsQuery();

            $counts = [
                'total'       => $scope()->count(),
                'registered'  => $scope()->whereNotNull('user_id')->count(),
                'pending'     => $scope()->whereNull('user_id')->count(),
                'field_study' => $scope()->where('program_type', 'Field Study')->count(),
                'internship'  => $scope()->where('program_type', 'Internship')->count(),
                'completed'   => $scope()->whereNotNull('internship_completed_at')->count(),
                'deployed'    => $scope()->whereHas('deployments', fn ($d) => $d
                    ->whereNotNull('supervisor_id')
                    ->whereNull('completed_at')
                )->count(),
            ];
        }

        $recentImports = Import::where('imported_by', $user->id)
            ->latest()
            ->limit(5)
            ->get();

        return view('program-head.dashboard', compact(
            'head',
            'courseCode',
            'hasProgram',
            'counts',
            'recentImports'
        ));
    }
}
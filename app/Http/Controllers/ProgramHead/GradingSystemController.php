<?php

namespace App\Http\Controllers\ProgramHead;

use App\Helpers\ActivityLogger;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\GradingWeight;
use App\Models\StagePeriod;
use Illuminate\Http\Request;

/**
 * Grading System: the Program Head sets the percentages per batch (school year).
 * Only new batches can be changed (no student deployed in that school year yet),
 * so grades of students already in progress never change.
 */
class GradingSystemController extends Controller
{
    public function index()
    {
        $current = StagePeriod::currentSchoolYear();
        $first   = (int) substr($current, 0, 4);

        // This year, the next two, and every year that has a row or students.
        $years = collect([$current, ($first + 1) . '-' . ($first + 2), ($first + 2) . '-' . ($first + 3)])
            ->merge(GradingWeight::pluck('school_year'))
            ->merge(Deployment::whereNotNull('school_year')->distinct()->pluck('school_year'))
            ->filter(fn ($y) => preg_match('/^\d{4}-\d{4}$/', (string) $y))
            ->unique()
            ->sortDesc()
            ->values();

        $rows = GradingWeight::with('updatedBy')->get()->keyBy('school_year');

        $batches = $years->map(function ($year) use ($rows, $current) {
            $own     = $rows->get($year);
            $applied = GradingWeight::rowFor($year);

            return [
                'school_year' => $year,
                'weights'     => GradingWeight::weightsFor($year),
                'own'         => $own,
                // Where the percentages come from when the year has no row of its own.
                'source'      => $own ? 'Set for this batch' : ($applied ? 'Same as ' . $applied->school_year : 'Default'),
                'locked'      => GradingWeight::isLocked($year),
                'students'    => Deployment::where('school_year', $year)->distinct('student_id')->count('student_id'),
                'is_current'  => $year === $current,
            ];
        });

        return view('program-head.grading-system.index', compact('batches', 'current'));
    }

    public function update(Request $request, string $schoolYear)
    {
        abort_unless(preg_match('/^\d{4}-\d{4}$/', $schoolYear), 404);

        if (GradingWeight::isLocked($schoolYear)) {
            return back()->with('error', "The {$schoolYear} batch already has students (or has passed), so its percentages can no longer change.");
        }

        $data = $request->validate([
            'fs2_activities'        => ['required', 'numeric', 'min:0', 'max:100'],
            'fs2_school'            => ['required', 'numeric', 'min:0', 'max:100'],
            'internship_activities' => ['required', 'numeric', 'min:0', 'max:100'],
            'internship_evaluation' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $errors = [];
        if (abs($data['fs2_activities'] + $data['fs2_school'] - 100) > 0.001) {
            $errors['fs2_activities'] = 'Field Study 2 must add up to 100%.';
        }
        if (abs($data['internship_activities'] + $data['internship_evaluation'] - 100) > 0.001) {
            $errors['internship_activities'] = 'Internship must add up to 100%.';
        }
        if ($errors) {
            return back()->withInput()->withErrors($errors)->with('editing', $schoolYear);
        }

        $row = GradingWeight::updateOrCreate(
            ['school_year' => $schoolYear],
            $data + ['updated_by' => $request->user()->id]
        );

        ActivityLogger::log('update', 'Grading System', sprintf(
            'Set the %s percentages: FS1 100%% activities; FS2 %s%% activities + %s%% Cooperating Teacher; Internship %s%% activities + %s%% evaluation.',
            $schoolYear,
            GradingWeight::pct($row->fs2_activities / 100), GradingWeight::pct($row->fs2_school / 100),
            GradingWeight::pct($row->internship_activities / 100), GradingWeight::pct($row->internship_evaluation / 100)
        ), $row);

        return redirect()->route('program-head.grading-system.index')
            ->with('success', "Percentages saved for the {$schoolYear} batch.");
    }

    /** Remove a new batch's own percentages (it goes back to the earlier batch / default). */
    public function destroy(string $schoolYear)
    {
        abort_unless(preg_match('/^\d{4}-\d{4}$/', $schoolYear), 404);

        if (GradingWeight::isLocked($schoolYear)) {
            return back()->with('error', "The {$schoolYear} batch already has students, so its percentages can no longer change.");
        }

        GradingWeight::where('school_year', $schoolYear)->delete();

        return redirect()->route('program-head.grading-system.index')
            ->with('success', "The {$schoolYear} batch now uses the earlier percentages again.");
    }
}

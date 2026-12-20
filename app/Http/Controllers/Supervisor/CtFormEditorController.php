<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CtFormVersion;
use App\Models\StagePeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The Supervisor makes and edits the Cooperating Teacher's Field Study evaluation form.
 * One form per school year. After teachers used it, a change is saved as a new version
 * so forms already signed stay as they were.
 */
class CtFormEditorController extends Controller
{
    public function edit(Request $request)
    {
        $schoolYear = $this->schoolYear($request);
        $version    = CtFormVersion::currentFor($schoolYear)->load('criteria');

        return view('supervisor.field-study-forms.template', [
            'schoolYear'  => $schoolYear,
            'years'       => StagePeriod::schoolYearOptions()->merge([$schoolYear])->unique()->sortDesc()->values(),
            'version'     => $version,
            'used'        => $version->usedByTeachers(),
            'usedCount'   => $version->evaluations()->count(),
            'versions'    => CtFormVersion::where('school_year', $schoolYear)->orderByDesc('version')->get(),
            'total'       => CtFormVersion::TOTAL_POINTS,
        ]);
    }

    public function update(Request $request)
    {
        $schoolYear = $this->schoolYear($request);

        $data = $request->validate([
            'title'                     => ['required', 'string', 'max:150'],
            'subtitle'                  => ['nullable', 'string', 'max:150'],
            'direction'                 => ['nullable', 'string', 'max:1000'],
            'principal_heading'         => ['required', 'string', 'max:100'],
            'teacher_signature_label'   => ['required', 'string', 'max:150'],
            'principal_signature_label' => ['required', 'string', 'max:150'],
            'criteria'                  => ['required', 'array', 'min:1', 'max:' . CtFormVersion::MAX_CRITERIA],
            'criteria.*.section'        => ['nullable', 'string', 'max:150'],
            'criteria.*.name'           => ['required', 'string', 'max:150'],
            'criteria.*.description'    => ['nullable', 'string', 'max:1000'],
            'criteria.*.points'         => ['required', 'integer', 'min:1', 'max:100'],
        ], [
            'criteria.*.name.required'   => 'Every row needs a name.',
            'criteria.*.points.required' => 'Every row needs its points.',
            'criteria.*.points.integer'  => 'Points must be whole numbers.',
        ]);

        $sum = collect($data['criteria'])->sum(fn ($c) => (int) $c['points']);

        if ($sum !== CtFormVersion::TOTAL_POINTS) {
            throw ValidationException::withMessages([
                'criteria' => "The points add up to {$sum}. They must add up to " . CtFormVersion::TOTAL_POINTS . ', because the total is the student\'s school grade.',
            ]);
        }

        $before  = CtFormVersion::currentFor($schoolYear);
        $version = CtFormVersion::saveEdit($schoolYear, $data, $request->user()->id);

        ActivityLog::record(
            'Edited evaluation form',
            'Field Study',
            "Saved the Cooperating Teacher evaluation form of {$schoolYear} (version {$version->version})."
        );

        $note = $version->id !== $before->id
            ? "Saved as version {$version->version}. Forms already filled keep their old version."
            : 'The evaluation form was saved.';

        return redirect()->route('supervisor.field-study-forms.template', ['school_year' => $schoolYear])->with('success', $note);
    }

    private function schoolYear(Request $request): string
    {
        $year = (string) $request->input('school_year', '');

        return preg_match('/^\d{4}-\d{4}$/', $year) ? $year : StagePeriod::currentSchoolYear();
    }
}

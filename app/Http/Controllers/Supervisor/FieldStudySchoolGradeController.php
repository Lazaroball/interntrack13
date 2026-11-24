<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\FieldStudyFormSchedule;
use App\Models\FieldStudySchoolGrade;
use App\Models\PartnerSchool;
use App\Models\Student;
use App\Models\Supervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The supervisor no longer fills the form. They only choose the date a school's
 * form opens for its Cooperating Teacher, and view what was submitted.
 */
class FieldStudySchoolGradeController extends Controller
{
    private function supervisor(Request $request): Supervisor
    {
        $supervisor = Supervisor::where('user_id', $request->user()->id)->first();

        abort_unless($supervisor !== null, 403, 'No supervisor profile found for this account.');

        return $supervisor;
    }

    private function fieldStudyDeployments(Supervisor $supervisor)
    {
        return $supervisor->deployments()
            ->with(['student.fieldStudySchoolGrade', 'partnerSchool'])
            ->where('program', 'Field Study')
            ->where('status', '!=', 'cancelled');
    }

    /** GET /supervisor/field-study-forms */
    public function index(Request $request)
    {
        $supervisor = $this->supervisor($request);

        $rows = $this->fieldStudyDeployments($supervisor)->get()
            ->filter(fn ($d) => $d->student && $d->student->archived_at === null)
            ->map(fn ($d) => [
                'student'    => $d->student,
                'deployment' => $d,
                'form'       => $d->student->fieldStudySchoolGrade,
            ])
            ->sortBy(fn ($r) => $r['student']->last_name . ' ' . $r['student']->first_name)
            ->values();

        $schedules = FieldStudyFormSchedule::all()->keyBy('partner_school_id');

        $schools = $rows
            ->filter(fn ($r) => $r['deployment']->partnerSchool)
            ->groupBy(fn ($r) => $r['deployment']->partner_school_id)
            ->map(function ($group) use ($schedules) {
                $school = $group->first()['deployment']->partnerSchool;

                return [
                    'id'        => $school->id,
                    'name'      => $school->school_name,
                    'type'      => (string) $school->school_type,
                    'students'  => $group->count(),
                    'submitted' => $group->filter(fn ($r) => $r['form']?->submitted_at)->count(),
                    'schedule'  => $schedules->get($school->id),
                ];
            })
            ->sortBy(fn ($s) => strtolower($s['name']))
            ->values();

        // The three fixed types, so the filter always shows all of them
        $schoolTypes = collect(PartnerSchool::TYPES);

        $programs = $rows->map(fn ($r) => $r['student']->program)->filter()->unique()->sort()->values();
        $blocks   = $rows->map(fn ($r) => (string) $r['student']->block)->filter()->unique()->sort(SORT_NATURAL)->values();
        $schoolNames = $rows->map(fn ($r) => $r['deployment']->partnerSchool?->school_name)
            ->filter()->unique()->sort()->values();

        $today = now(DailyLog::TZ)->toDateString();

        return view('supervisor.field-study-forms.index', compact(
            'rows', 'schools', 'schoolTypes', 'programs', 'blocks', 'schoolNames', 'today'
        ));
    }

    /** PUT /supervisor/field-study-forms/schedule */
    public function saveSchedule(Request $request)
    {
        $supervisor = $this->supervisor($request);
        $today      = now(DailyLog::TZ)->toDateString();

        $data = $request->validate([
            'partner_school_id' => ['required', 'integer', 'exists:partner_schools,id'],
            'opens_on'          => ['required', 'date', 'after_or_equal:' . $today],
        ], [
            'opens_on.after_or_equal' => 'The opening date cannot be in the past. Pick today or a later date.',
        ]);

        $schoolId = (int) $data['partner_school_id'];

        $ownsSchool = $this->fieldStudyDeployments($supervisor)
            ->where('partner_school_id', $schoolId)
            ->whereHas('student', fn ($q) => $q->whereNull('archived_at'))
            ->exists();

        abort_unless($ownsSchool, 403, 'You have no Field Study students at this school.');

        $alreadySubmitted = FieldStudySchoolGrade::whereNotNull('submitted_at')
            ->whereHas('deployment', fn ($q) => $q->where('partner_school_id', $schoolId))
            ->exists();

        if ($alreadySubmitted) {
            return back()->with('error', 'The Cooperating Teacher already submitted a form at this school, so the date can no longer be changed.');
        }

        FieldStudyFormSchedule::updateOrCreate(
            ['partner_school_id' => $schoolId],
            ['opens_on' => $data['opens_on'], 'supervisor_id' => $supervisor->id]
        );

        $name = PartnerSchool::withTrashed()->find($schoolId)?->school_name;

        return back()->with('success', "The form for {$name} opens on " . date('M d, Y', strtotime($data['opens_on'])) . '.');
    }

    /** GET /supervisor/field-study-forms/{student}/photo */
    public function photo(Request $request, Student $student)
    {
        $supervisor = $this->supervisor($request);

        abort_unless(
            $supervisor->deployments()
                ->where('student_id', $student->id)
                ->where('program', 'Field Study')
                ->where('status', '!=', 'cancelled')
                ->exists(),
            403
        );

        $form = $student->fieldStudySchoolGrade;

        abort_if(! $form || empty($form->form_photo_path), 404);
        abort_unless(Storage::disk('local')->exists($form->form_photo_path), 404);

        return Storage::disk('local')->response($form->form_photo_path);
    }
}
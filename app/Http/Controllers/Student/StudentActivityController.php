<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityScore;
use App\Models\ActivitySubmission;
use App\Models\Deployment;
use App\Models\RequirementSchedule;
use App\Models\StagePeriod;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\ActivityPeriod;

class StudentActivityController extends Controller
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'];

    private function currentStudent(): Student
    {
        $student = Student::where('user_id', Auth::id())->first();

        abort_unless($student !== null, 403, 'No student profile found for this account.');

        return $student;
    }

    private function stageDeployment(Student $student, string $stage): ?Deployment
    {
        return $student->deployments()
            ->where('program', $stage)
            ->where('status', '!=', 'cancelled')
            ->latest('id')
            ->first();
    }

    private function isReady(Student $student, string $stage, ?Deployment $d): bool
    {
        $accepted = $stage === 'Internship'
            ? $student->internship_status === 'accepted'
            : $student->field_study_status === 'accepted';

        return $accepted && $d !== null && $d->is_approved && $d->deployment_date !== null;
    }

   private function stageClosed(Student $student, string $stage, ?int $level): bool
{
    return $student->activitiesLocked($stage, $level);
}

   private function periodFor(Student $student, string $stage, ?int $level): StagePeriod
{
    return ActivityPeriod::resolve(
        $this->stageDeployment($student, $stage)?->school_year ?: StagePeriod::currentSchoolYear(),
        StagePeriod::keyFor($stage, $level)
    );
}

    /* ---------------------------------- Page ---------------------------------- */

    public function index(Request $request)
    {
        $student    = $this->currentStudent();
        $stage      = $student->active_stage;
        $deployment = $this->stageDeployment($student, $stage);
        $ready      = $this->isReady($student, $stage, $deployment);
        $periods = ActivityPeriod::allFor($deployment?->school_year ?: StagePeriod::currentSchoolYear());

        $level  = null;
        $levels = [];

        if ($stage === 'Field Study') {
            foreach ([1 => StagePeriod::FIELD_STUDY_1, 2 => StagePeriod::FIELD_STUDY_2] as $n => $key) {
                $levels[$n] = ['label' => $periods->get($key)->label(), 'state' => $periods->get($key)->state()];
            }

            $requested = (int) $request->query('level', 0);
            $level     = in_array($requested, [1, 2], true) ? $requested : ($student->current_field_study_level ?? 2);
        }

        $period = $periods->get(StagePeriod::keyFor($stage, $level));
        $weeks  = [];

        if ($ready && $period->hasStarted()) {
            $activities = Activity::active()->forStage($stage)->forLevel($level)->appliesTo($student->id)
                ->with('schedules')->orderBy('name')->get();

            $weeks = Activity::buildWeeks(
                $period,
                $activities,
                ActivityScore::where('student_id', $student->id)->whereIn('activity_id', $activities->pluck('id'))->get(),
                ActivitySubmission::where('student_id', $student->id)->whereIn('activity_id', $activities->pluck('id'))->get()
            );
        }

        return view('student.activities.index', [
            'student'       => $student,
            'stage'         => $stage,
            'level'         => $level,
            'levels'        => $levels,
            'period'        => $period,
            'periodMessage' => $period->submissionBlockReason(),
            'ready'         => $ready,
            'weeks'         => $weeks,
            'openWeek'      => (int) $request->query('week', 0),
            'summary'       => Activity::summaryFor($student, $stage, $level),
            'breakdown'     => $stage === 'Field Study' ? $student->fieldStudyBreakdown($level) : null,
            'evaluation'    => $stage === 'Internship' ? $student->confirmedInternshipEvaluation() : null,
            'stageClosed'   => $this->stageClosed($student, $stage, $level),
        ]);
    }

    /* --------------------------------- Upload --------------------------------- */

    private function blockReason(Student $student, Activity $a, int $week, string $day): ?string
    {
        $any = RequirementSchedule::ANY_DAY;

        if ($a->student_id !== null && (int) $a->student_id !== $student->id) {
            return 'This activity is not assigned to you.';
        }

        if ($a->stage !== $student->active_stage) {
            return 'This activity is not part of your current stage.';
        }

        if ($this->stageClosed($student, $a->stage, $a->level)) {
            return 'This stage is already completed.';
        }

        $deployment = $this->stageDeployment($student, $a->stage);

        if (! $this->isReady($student, $a->stage, $deployment)) {
            return 'You can submit activities after your deployment is approved.';
        }

        $period = $this->periodFor($student, $a->stage, $a->level);

        if ($reason = $period->submissionBlockReason()) {
            return $reason;
        }

        if ($a->is_per_week !== ($day === $any)) {
            return $a->is_per_week
                ? 'This activity is submitted once per week, not per day.'
                : 'This activity must be submitted for a specific day.';
        }

        if (! $a->isScheduledFor($week, $day)) {
            return 'This activity is not scheduled for that week and day.';
        }

        $today = Carbon::today();

        if ($a->is_per_week) {
            $start = $period->weekStart($week);

            return (! $period->containsWeek($week) || $start === null || $start->gt($today))
                ? 'That week is not open yet.'
                : null;
        }

        $date = $period->slotDate($week, $day);

        return (! $date || ! $period->containsDate($date) || $date->gt($today))
            ? 'That week or day is not open yet.'
            : null;
    }

    public function store(Request $request)
    {
        $student = $this->currentStudent();

        $v = $request->validate([
            'activity_id' => ['required', 'exists:activities,id'],
            'week_number' => ['required', 'integer', 'between:1,' . RequirementSchedule::MAX_WEEKS],
            'day_of_week' => ['required', Rule::in([...Deployment::DAYS, RequirementSchedule::ANY_DAY])],
            'file'        => ['required', 'file', 'mimes:' . implode(',', self::ALLOWED_EXTENSIONS), 'max:5120'],
        ], [
            'file.mimes' => 'Only images (JPG, PNG), Word (DOC, DOCX) and Excel (XLS, XLSX) files are allowed.',
            'file.max'   => 'The file must not be larger than 5 MB.',
        ]);

        $activity = Activity::active()->find($v['activity_id']);

        abort_if($activity === null, 403, 'You are not currently allowed to submit this activity.');

        $week = (int) $v['week_number'];
        $day  = $v['day_of_week'];

        if ($reason = $this->blockReason($student, $activity, $week, $day)) {
            return back()->with('error', $reason);
        }

        $slot = ['activity_id' => $activity->id, 'student_id' => $student->id, 'week_number' => $week, 'day_of_week' => $day];

        $existing = ActivitySubmission::where($slot)->first();

        if (ActivityScore::where($slot)->exists() || $existing?->is_locked) {
            return back()->with('error', 'This activity was already checked by the coordinator and can no longer be changed.');
        }

        $newStatus = in_array($existing?->status, [ActivitySubmission::STATUS_REJECTED, ActivitySubmission::STATUS_RESUBMITTED], true)
            ? ActivitySubmission::STATUS_RESUBMITTED
            : ActivitySubmission::STATUS_PENDING;

        $file = $request->file('file');
        $ext  = strtolower($file->getClientOriginalExtension());

        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $ext = $file->guessExtension() ?: 'bin';
        }

        $oldPath = $existing?->file_path;
        $stored  = $file->storeAs("activities/{$student->id}", Str::random(40) . '.' . $ext, 'local');

        ActivitySubmission::updateOrCreate($slot, [
            'file_path'     => $stored,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'status'        => $newStatus,
            'submitted_at'  => now(),
            'reviewed_at'   => null,
            'reviewed_by'   => null,
        ]);

        if ($oldPath && $oldPath !== $stored) {
            Storage::disk('local')->delete($oldPath);
        }

        $query = ['week' => $week];

        if ($activity->stage === 'Field Study') {
            $query['level'] = $activity->level ?? 1;
        }

        return redirect()->route('student.activities', $query)->with(
            'success',
            $newStatus === ActivitySubmission::STATUS_RESUBMITTED
                ? 'Activity resubmitted. Your coordinator will check it again.'
                : ($existing ? 'File updated. Your coordinator will check the new file.' : 'Activity submitted successfully.')
        );
    }

    /** Stream the student's own file. Inline by default, or ?download=1. */
    public function show(Request $request, ActivitySubmission $submission)
    {
        $student = $this->currentStudent();

        abort_unless($submission->student_id === $student->id, 403, 'You do not have access to this file.');
        abort_if(empty($submission->file_path), 404, 'No file submitted.');
        abort_unless(Storage::disk('local')->exists($submission->file_path), 404, 'File not found.');

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($submission->file_path, $submission->display_name);
        }

        return Storage::disk('local')->response($submission->file_path, $submission->display_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
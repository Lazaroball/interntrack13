<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Concerns\DecodesCameraPhoto;
use App\Http\Controllers\Concerns\DecodesSignature;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CooperatingTeacher;
use App\Models\Deployment;
use App\Models\DtrSchedule;
use App\Models\DtrSubmission;
use App\Models\Student;
use App\Services\DtrReport;
use App\Support\Notices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The Cooperating Teacher signs the Daily Time Record of a student for a stage and submits it.
 * Signing is on screen (drawn) and/or a photo of the paper DTR signed by hand: one of them is needed.
 * The stage's reviewer then checks it; a confirmed DTR validates the student's hours.
 */
class TeacherDtrController extends Controller
{
    use DecodesSignature;
    use DecodesCameraPhoto;

    private const SIGNATURES = 'dtr_signatures';
    private const PHOTOS     = 'dtr_photos';

    private function teacher(Request $request): CooperatingTeacher
    {
        return $request->attributes->get('teacher');
    }

    /** The stage asked for. The student must have a deployment of it at this teacher's school. */
    private function stage(Request $request, CooperatingTeacher $teacher, Student $student): string
    {
        abort_unless($teacher->servesStudent($student), 403);

        $stage = DtrReport::stageFor($student, $request->input('stage', $request->query('stage')));

        abort_unless(
            Deployment::where('student_id', $student->id)->where('program', $stage)
                ->where('partner_school_id', $teacher->partner_school_id)->where('status', '!=', 'cancelled')->exists(),
            404
        );

        return $stage;
    }

    /** Why this DTR cannot be signed right now, or null when it can. */
    private function blockedReason(Student $student, string $stage, CooperatingTeacher $teacher, ?DtrSubmission $current): ?string
    {
        $schedule = DtrSchedule::forSchool($teacher->partner_school_id, $stage);

        if (! $schedule) {
            return 'The supervisor has not set the opening date yet';
        }
        if (! $schedule->isOpen()) {
            return 'Opens ' . $schedule->opens_on->format('M j, Y');
        }
        if ($current?->isConfirmed()) {
            return 'Already confirmed';
        }
        if (DtrReport::countedDays($student, $stage) === 0) {
            return 'No confirmed attendance yet';
        }

        return null;
    }

    /** GET /teacher/dtr  (every student and stage at this school, to sign several at once) */
    public function index(Request $request)
    {
        $teacher = $this->teacher($request);
        $stage   = in_array($request->query('stage'), DtrReport::STAGES, true) ? $request->query('stage') : null;

        $rows = [];

        $deployments = Deployment::with('student')
            ->where('partner_school_id', $teacher->partner_school_id)->where('status', '!=', 'cancelled')
            ->whereIn('program', DtrReport::STAGES)
            ->when($stage, fn ($q) => $q->where('program', $stage))
            ->whereIn('student_id', $teacher->studentsQuery()->select('id'))
            ->get()
            ->unique(fn ($d) => $d->student_id . '|' . $d->program);

        foreach ($deployments as $d) {
            $current = DtrSubmission::forStudent($d->student, $d->program);

            $rows[] = [
                'student' => $d->student,
                'stage'   => $d->program,
                'hours'   => DtrReport::countedHours($d->student, $d->program),
                'current' => $current,
                'blocked' => $this->blockedReason($d->student, $d->program, $teacher, $current),
            ];
        }

        usort($rows, fn ($a, $b) => [$a['stage'], $a['student']->last_name, $a['student']->first_name] <=> [$b['stage'], $b['student']->last_name, $b['student']->first_name]);

        return view('teacher.dtr.index', ['rows' => $rows, 'stage' => $stage, 'teacher' => $teacher]);
    }

    /** POST /teacher/dtr/sign-all  (one signature for the chosen students) */
    public function bulk(Request $request)
    {
        $teacher = $this->teacher($request);

        $data = $request->validate([
            'items'             => ['required', 'array', 'min:1', 'max:200'],
            'items.*'           => ['string', 'regex:/^\d+\|(Field Study|Internship)$/'],
            'teacher_signature' => ['required', 'string'],
            'confirm'           => ['accepted'],
        ], [
            'items.required'            => 'Select at least one student.',
            'teacher_signature.required' => 'Please sign in the box.',
            'confirm.accepted'          => 'Please confirm that the hours listed are correct.',
        ]);

        $png = $this->decodeSignature($data['teacher_signature'], 'teacher_signature');

        $signed  = 0;
        $skipped = [];

        foreach (array_unique($data['items']) as $item) {
            [$studentId, $stage] = explode('|', $item, 2);

            $student = Student::find((int) $studentId);

            if (! $student || ! $teacher->servesStudent($student)
                || ! Deployment::where('student_id', $student->id)->where('program', $stage)
                    ->where('partner_school_id', $teacher->partner_school_id)->where('status', '!=', 'cancelled')->exists()) {
                continue;
            }

            $current = DtrSubmission::forStudent($student, $stage);

            if ($reason = $this->blockedReason($student, $stage, $teacher, $current)) {
                $skipped[] = $student->full_name . ' (' . $stage . '): ' . $reason;
                continue;
            }

            $path = self::SIGNATURES . '/' . Str::uuid() . '.png';
            Storage::disk('local')->put($path, $png);
            $oldSig = $current?->teacher_signature_path;

            try {
                DtrSubmission::updateOrCreate(['student_id' => $student->id, 'stage' => $stage], [
                    'partner_school_id'           => $teacher->partner_school_id,
                    'cooperating_teacher_id'      => $teacher->id,
                    'cooperating_teacher_user_id' => $teacher->user_id,
                    'cooperating_teacher_name'    => $teacher->full_name,
                    'total_hours'                 => DtrReport::countedHours($student, $stage),
                    'days'                        => DtrReport::countedDays($student, $stage),
                    'teacher_signature_path'      => $path,
                    'submitted_at'                => now(),
                    'returned_at'                 => null,
                    'return_reason'               => null,
                    'returned_by_name'            => null,
                ]);
            } catch (\Throwable $e) {
                Storage::disk('local')->delete($path);
                throw $e;
            }

            if ($oldSig) {
                Storage::disk('local')->delete($oldSig);
            }

            $this->notifyChecker($student, $stage, $teacher);
            ActivityLog::record('Submitted DTR', $stage, "Signed and submitted the DTR of {$student->full_name}.", $student);
            $signed++;
        }

        $message = $signed . ' DTR' . ($signed === 1 ? '' : 's') . ' signed and submitted for checking.';

        $redirect = redirect()->route('teacher.dtr.index', array_filter(['stage' => $request->input('stage')]));

        if ($skipped) {
            $redirect->with('error', 'Not signed: ' . implode('; ', $skipped) . '.');
        }

        return $signed > 0 ? $redirect->with('success', $message) : $redirect->with('error', 'No DTR was signed. ' . implode('; ', $skipped));
    }

    /** GET /teacher/dtr/{student}?stage= */
    public function form(Request $request, Student $student)
    {
        $teacher = $this->teacher($request);
        $stage   = $this->stage($request, $teacher, $student);

        return view('teacher.dtr.form', [
            'student'    => $student,
            'stage'      => $stage,
            'report'     => DtrReport::build($student, $stage, null, null, $teacher->partner_school_id),
            'submission' => DtrSubmission::forStudent($student, $stage),
            'teacher'    => $teacher,
            'schedule'   => DtrSchedule::forSchool($teacher->partner_school_id, $stage),
        ]);
    }

    /** POST /teacher/dtr/{student} */
    public function submit(Request $request, Student $student)
    {
        $teacher = $this->teacher($request);
        $stage   = $this->stage($request, $teacher, $student);

        $data = $request->validate([
            'teacher_signature' => ['nullable', 'string'],
            'photo_data'        => ['nullable', 'string'],
            'confirm'           => ['accepted'],
        ], ['confirm.accepted' => 'Please confirm that the hours listed are correct.']);

        $schedule = DtrSchedule::forSchool($teacher->partner_school_id, $stage);

        if (! $schedule) {
            return back()->with('error', 'The supervisor has not set the opening date of the DTR for your school yet.');
        }

        if (! $schedule->isOpen()) {
            return back()->with('error', 'The DTR opens on ' . $schedule->opens_on->format('F j, Y') . '.');
        }

        $current = DtrSubmission::forStudent($student, $stage);

        if ($current?->isConfirmed()) {
            return back()->with('error', 'This DTR is already confirmed and cannot be changed.');
        }

        $days = DtrReport::countedDays($student, $stage);

        if ($days === 0) {
            return back()->with('error', 'There is no confirmed attendance to sign yet.');
        }

        $signed = filled($data['teacher_signature'] ?? null) || filled($current?->teacher_signature_path);
        $photo  = filled($data['photo_data'] ?? null) || filled($current?->form_photo_path);

        if (! $signed && ! $photo) {
            return back()->withInput()->withErrors([
                'photo_data' => 'Please sign in the box, or take a photo of the printed DTR signed by hand.',
            ]);
        }

        $sigPath   = null;
        $photoPath = null;

        if (filled($data['teacher_signature'] ?? null)) {
            $png     = $this->decodeSignature($data['teacher_signature'], 'teacher_signature');
            $sigPath = self::SIGNATURES . '/' . Str::uuid() . '.png';
            Storage::disk('local')->put($sigPath, $png);
        }

        if (filled($data['photo_data'] ?? null)) {
            [$binary, $extension] = $this->decodeCameraPhoto($data['photo_data']);
            $photoPath = self::PHOTOS . '/' . Str::uuid() . '.' . $extension;
            Storage::disk('local')->put($photoPath, $binary);
        }

        $oldSig   = $current?->teacher_signature_path;
        $oldPhoto = $current?->form_photo_path;

        try {
            $submission = DB::transaction(function () use ($student, $stage, $teacher, $days, $sigPath, $photoPath, $current) {
                $values = [
                    'partner_school_id'           => $teacher->partner_school_id,
                    'cooperating_teacher_id'      => $teacher->id,
                    'cooperating_teacher_user_id' => $teacher->user_id,
                    'cooperating_teacher_name'    => $teacher->full_name,
                    'total_hours'                 => DtrReport::countedHours($student, $stage),
                    'days'                        => $days,
                    'submitted_at'                => now(),
                    'returned_at'                 => null,
                    'return_reason'               => null,
                    'returned_by_name'            => null,
                ];

                if ($sigPath) {
                    $values['teacher_signature_path'] = $sigPath;
                }

                if ($photoPath) {
                    $values += ['form_photo_path' => $photoPath, 'photo_captured_at' => now()];
                }

                return DtrSubmission::updateOrCreate(['student_id' => $student->id, 'stage' => $stage], $values);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete(array_filter([$sigPath, $photoPath]));
            throw $e;
        }

        // Replaced files are no longer needed.
        if ($sigPath && $oldSig) {
            Storage::disk('local')->delete($oldSig);
        }
        if ($photoPath && $oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
        }

        $this->notifyChecker($student, $stage, $teacher);

        ActivityLog::record('Submitted DTR', $stage, "Signed and submitted the DTR of {$student->full_name}.", $student);

        return redirect()->route('teacher.dtr.form', ['student' => $student, 'stage' => $stage])
            ->with('success', 'The DTR was submitted for checking.');
    }

    /** GET /teacher/dtr/{student}/photo?stage= */
    public function photo(Request $request, Student $student)
    {
        $teacher    = $this->teacher($request);
        $stage      = $this->stage($request, $teacher, $student);
        $submission = DtrSubmission::forStudent($student, $stage);

        abort_if(! $submission || ! $submission->form_photo_path, 404);
        abort_unless(Storage::disk('local')->exists($submission->form_photo_path), 404);

        return Storage::disk('local')->response($submission->form_photo_path);
    }

    private function notifyChecker(Student $student, string $stage, CooperatingTeacher $teacher): void
    {
        $vars = ['student' => $student->full_name, 'stage' => $stage, 'teacher' => $teacher->full_name];

        try {
            if (DtrSubmission::checkerFor($stage) === 'supervising_teacher') {
                Notices::supervisingTeachers($student->program, 'dtr.submitted', $vars, route('supervising-teacher.dtr.show', ['student' => $student, 'stage' => $stage]));
            } else {
                Notices::coordinators('dtr.submitted', $vars, route('coordinator.dtr.show', ['student' => $student, 'stage' => $stage]));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}

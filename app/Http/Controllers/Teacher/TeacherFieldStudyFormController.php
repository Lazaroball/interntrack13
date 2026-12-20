<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Concerns\DecodesCameraPhoto;
use App\Http\Controllers\Concerns\DecodesSignature;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CooperatingTeacher;
use App\Models\CtEvaluation;
use App\Models\CtEvaluationScore;
use App\Models\CtFormVersion;
use App\Models\Deployment;
use App\Models\FieldStudyFormSchedule;
use App\Models\FieldStudySchoolGrade;
use App\Models\FieldStudySchoolGradeRevision;
use App\Models\StagePeriod;
use App\Models\Student;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Cooperating Teacher submits the Field Study school grade (Total Points +
 * photo of the signed form). Can edit or delete until the Supervising Teacher confirms.
 * If the Supervising Teacher returns the form, the teacher fixes it and resubmits.
 * Any Field Study student at the school can be graded, FS1 or FS2.
 */
class TeacherFieldStudyFormController extends Controller
{
    use DecodesSignature;
    use DecodesCameraPhoto;

    private const DIRECTORY = 'field_study_forms';

    private const SIGNATURES = 'ct_signatures';

    /** FS1 and FS2 run side by side. Only a finished Field Study is excluded. */
    private function isFieldStudyOpenToGrade(Student $student): bool
    {
        return $student->archived_at === null
            && $student->field_study_completed_at === null;
    }

    private function deploymentFor(CooperatingTeacher $teacher, Student $student): Deployment
    {
        $deployment = $teacher->activeDeployments()
            ->with('partnerSchool')
            ->where('student_id', $student->id)
            ->where('program', 'Field Study')
            ->latest('id')
            ->first();

        abort_unless($deployment && $student->archived_at === null, 403, 'This student is not in Field Study at your school.');
        abort_unless($this->isFieldStudyOpenToGrade($student), 403, 'Field Study is already completed for this student.');

        return $deployment;
    }

    /** GET /teacher/field-study */
    public function index(Request $request)
    {
        $teacher = $request->attributes->get('teacher');

        $schedules = FieldStudyFormSchedule::all()->keyBy('partner_school_id');

        $rows = $teacher->activeDeployments()
            ->where('program', 'Field Study')
            ->with('student.fieldStudySchoolGrade')
            ->get()
            ->filter(fn ($d) => $d->student && $this->isFieldStudyOpenToGrade($d->student))
            ->map(function ($d) use ($schedules) {
                $s = $d->student;

                return [
                    'student'  => $s,
                    'form'     => $s->fieldStudySchoolGrade,
                    'schedule' => $schedules->get($d->partner_school_id),
                ];
            })
            ->sortBy(fn ($r) => $r['student']->last_name . ' ' . $r['student']->first_name)
            ->values();

        return view('teacher.field-study.index', compact('teacher', 'rows'));
    }

    /** GET /teacher/field-study/{student} */
    public function form(Request $request, Student $student)
    {
        $teacher    = $request->attributes->get('teacher');
        $deployment = $this->deploymentFor($teacher, $student);
        $form       = $student->fieldStudySchoolGrade;
        $schedule   = FieldStudyFormSchedule::forSchool($deployment->partner_school_id);

        $evaluation = CtEvaluation::with('scores')->where('student_id', $student->id)->first();
        $version    = $this->versionFor($student, $deployment, $evaluation);

        return view('teacher.field-study.form', [
            'evaluation' => $evaluation,
            'version'    => $version,
            'teacher'    => $teacher,
            'student'    => $student,
            'deployment' => $deployment,
            'form'       => $form,
            'schedule'   => $schedule,
            'isOpen'     => $schedule?->isOpen() ?? false,
            'submitted'  => (bool) $form?->submitted_at,
            'history'    => FieldStudySchoolGradeRevision::where('student_id', $student->id)->orderBy('id')->get(),
        ]);
    }

    /** The form version this student is graded on: the one already used, or the school year's latest. */
    private function versionFor(Student $student, Deployment $deployment, ?CtEvaluation $evaluation): CtFormVersion
    {
        if ($evaluation) {
            return $evaluation->version()->with('criteria')->first();
        }

        return CtFormVersion::currentFor($deployment->school_year ?: StagePeriod::currentSchoolYear());
    }

    /** Validate the filled form. Returns the clean data (scores keyed by criterion id and the total). */
    private function validated(Request $request, CtFormVersion $version): array
    {
        $rules = [
            'evaluated_on'         => ['required', 'date'],
            'grade_level_observed' => ['required', 'string', 'max:100'],
            'comment'              => ['nullable', 'string', 'max:2000'],
            'confirm'              => ['accepted'],
            'teacher_signature'    => ['nullable', 'string'],
            'principal_signature'  => ['nullable', 'string'],
            'photo_data'           => ['nullable', 'string'],
            'scores'               => ['required', 'array'],
        ];
        $messages = [
            'confirm.accepted'             => 'Please confirm that the Principal signed this form in your presence.',
            'grade_level_observed.required' => 'Please enter the grade level observed.',
        ];

        foreach ($version->criteria as $c) {
            $rules["scores.{$c->id}"]             = ['required', 'numeric', 'min:0', 'max:' . $c->points];
            $messages["scores.{$c->id}.required"] = "Please give points for {$c->name}.";
            $messages["scores.{$c->id}.max"]      = "{$c->name} can have at most {$c->points} points.";
            $messages["scores.{$c->id}.numeric"]  = "Points for {$c->name} must be a number.";
        }

        $data = $request->validate($rules, $messages);

        $scores = [];
        foreach ($version->criteria as $c) {
            $scores[$c->id] = round((float) $data['scores'][$c->id], 2);
        }

        $data['scores'] = $scores;
        $data['total']  = round(array_sum($scores), 2);

        return $data;
    }

    /**
     * The form needs both signatures, or a photo of the paper form signed by hand.
     * A photo is optional when both signatures are there, and required when they are not.
     */
    private function requireSignedForm(array $data, ?CtEvaluation $current, ?FieldStudySchoolGrade $form): void
    {
        $teacherOk   = filled($data['teacher_signature'] ?? null) || filled($current?->teacher_signature_path);
        $principalOk = filled($data['principal_signature'] ?? null) || filled($current?->principal_signature_path);
        $photoOk     = filled($data['photo_data'] ?? null) || filled($form?->form_photo_path);

        if (! ($teacherOk && $principalOk) && ! $photoOk) {
            throw ValidationException::withMessages([
                'photo_data' => 'Please add both signatures (yours and the Principal\'s), or take a photo of the paper form signed by both.',
            ]);
        }
    }

    private function storePhoto(string $dataUrl): string
    {
        [$binary, $extension] = $this->decodeCameraPhoto($dataUrl);
        $path = self::DIRECTORY . '/' . Str::uuid() . '.' . $extension;
        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    private function storeSignature(string $binary): string
    {
        $path = self::SIGNATURES . '/' . Str::uuid() . '.png';
        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    /** POST /teacher/field-study/{student} */
    public function save(Request $request, Student $student)
    {
        $teacher    = $request->attributes->get('teacher');
        $deployment = $this->deploymentFor($teacher, $student);

        $schedule = FieldStudyFormSchedule::forSchool($deployment->partner_school_id);

        if (! $schedule || ! $schedule->isOpen()) {
            return back()->with('error', 'This form is not open yet.');
        }

        if ($student->fieldStudySchoolGrade?->submitted_at) {
            return back()->with('error', 'This form was already submitted. Use Edit instead.');
        }

        $version = $this->versionFor($student, $deployment, null);
        $data    = $this->validated($request, $version);

        $this->requireSignedForm($data, null, null);

        $teacherPng   = filled($data['teacher_signature'] ?? null) ? $this->decodeSignature($data['teacher_signature'], 'teacher_signature') : null;
        $principalPng = filled($data['principal_signature'] ?? null) ? $this->decodeSignature($data['principal_signature'], 'principal_signature') : null;
        $photoPath    = filled($data['photo_data'] ?? null) ? $this->storePhoto($data['photo_data']) : null;
        $paths        = array_values(array_filter([
            $teacherPng ? $this->storeSignature($teacherPng) : null,
            $principalPng ? $this->storeSignature($principalPng) : null,
        ]));
        $teacherPath   = $teacherPng ? $paths[0] : null;
        $principalPath = $principalPng ? $paths[count($paths) - 1] : null;
        if ($photoPath) { $paths[] = $photoPath; }

        $remarks = filled($data['comment'] ?? null) ? trim($data['comment']) : null;

        try {
            DB::transaction(function () use ($student, $deployment, $teacher, $version, $data, $teacherPath, $principalPath, $photoPath, $remarks) {
                $existing = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if ($existing?->submitted_at) {
                    throw new DomainException('This form was already submitted.');
                }

                $this->saveEvaluation($student, $deployment, $teacher, $version, $data, $teacherPath, $principalPath, null);

                $form = FieldStudySchoolGrade::updateOrCreate(
                    ['student_id' => $student->id],
                    [
                        'deployment_id'               => $deployment->id,
                        'supervisor_id'               => $deployment->supervisor_id,
                        'cooperating_teacher_id'      => $teacher->id,
                        'cooperating_teacher_user_id' => $teacher->user_id,
                        'cooperating_teacher_name'    => $teacher->full_name,
                        'cooperating_school'          => $deployment->partnerSchool?->school_name,
                        'principal_name'              => $deployment->partnerSchool?->principal_name,
                        'school_grade'                => $data['total'],
                        'remarks'                     => $remarks,
                        'form_photo_path'             => $photoPath,
                        'photo_captured_at'           => $photoPath ? now() : null,
                        'submitted_at'                => now(),
                        'returned_at'                 => null,
                        'returned_by'                 => null,
                        'return_reason'               => null,
                    ]
                );

                FieldStudySchoolGradeRevision::log($form, 'submitted', [
                    'new_grade'      => $data['total'],
                    'new_remarks'    => $remarks,
                    'new_photo_path' => $photoPath,
                ]);
            });
        } catch (DomainException $e) {
            Storage::disk('local')->delete($paths);

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            report($e);

            return back()->withInput()
                ->withErrors(['submit' => 'Something went wrong while saving the form. Please try again.']);
        }

        ActivityLog::record('Submitted evaluation form', 'Field Study', "Submitted the evaluation form of {$student->full_name} ({$data['total']} points).", $student);

        return redirect()->route('teacher.field-study.form', $student)
            ->with('success', 'The evaluation form was submitted and signed. The Supervising Teacher will check it. You can still edit or delete it until it is confirmed.');
    }

    /** Create or replace the filled form and its scores (the form is one per student). */
    private function saveEvaluation(Student $student, Deployment $deployment, CooperatingTeacher $teacher, CtFormVersion $version, array $data, ?string $teacherSig, ?string $principalSig, ?CtEvaluation $current): CtEvaluation
    {
        $values = [
            'deployment_id'            => $deployment->id,
            'cooperating_teacher_id'   => $teacher->id,
            'ct_form_version_id'       => $version->id,
            'evaluated_on'             => $data['evaluated_on'],
            'grade_level_observed'     => trim($data['grade_level_observed']),
            'cooperating_school'       => $deployment->partnerSchool?->school_name,
            'cooperating_teacher_name' => $teacher->full_name,
            'student_name'             => $student->full_name,
            'program'                  => $student->program,
            'subject_code'             => $student->block_course_code,
            'comment'                  => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
            'total_points'             => $data['total'],
            'principal_name'           => $deployment->partnerSchool?->principal_name,
            'submitted_at'             => now(),
        ];

        if ($teacherSig) {
            $values['teacher_signature_path'] = $teacherSig;
            $values['teacher_signed_at']      = now();
        }

        if ($principalSig) {
            $values['principal_signature_path'] = $principalSig;
            $values['principal_signed_at']      = now();
        }

        $evaluation = CtEvaluation::updateOrCreate(['student_id' => $student->id], $values);

        foreach ($data['scores'] as $criterionId => $points) {
            CtEvaluationScore::updateOrCreate(
                ['ct_evaluation_id' => $evaluation->id, 'ct_form_criterion_id' => $criterionId],
                ['points' => $points]
            );
        }

        return $evaluation;
    }

    /** PUT /teacher/field-study/{student}  (only while NOT confirmed; also resubmits a returned form) */
    public function update(Request $request, Student $student)
    {
        $teacher    = $request->attributes->get('teacher');
        $deployment = $this->deploymentFor($teacher, $student);

        $current = CtEvaluation::where('student_id', $student->id)->first();

        $version = $this->versionFor($student, $deployment, $current);
        $data    = $this->validated($request, $version);

        $this->requireSignedForm($data, $current, $student->fieldStudySchoolGrade);

        $teacherPng   = filled($data['teacher_signature'] ?? null) ? $this->decodeSignature($data['teacher_signature'], 'teacher_signature') : null;
        $principalPng = filled($data['principal_signature'] ?? null) ? $this->decodeSignature($data['principal_signature'], 'principal_signature') : null;

        $newTeacherPath   = $teacherPng ? $this->storeSignature($teacherPng) : null;
        $newPrincipalPath = $principalPng ? $this->storeSignature($principalPng) : null;
        $newPhotoPath     = filled($data['photo_data'] ?? null) ? $this->storePhoto($data['photo_data']) : null;
        $resubmitted      = false;
        $remarks          = filled($data['comment'] ?? null) ? trim($data['comment']) : null;

        try {
            DB::transaction(function () use ($student, $deployment, $teacher, $version, $data, $newTeacherPath, $newPrincipalPath, $newPhotoPath, $current, $remarks, &$resubmitted) {
                $form = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if (! $form || ! $form->submitted_at) {
                    throw new DomainException('There is no submitted form to edit.');
                }

                if ($form->confirmed_at) {
                    throw new DomainException('The Supervising Teacher already confirmed this grade, so it can no longer be edited.');
                }

                $wasReturned = $form->returned_at !== null;
                $oldGrade    = (float) $form->school_grade;
                $oldRemarks  = $form->remarks ?: null;
                $oldPhoto    = $form->form_photo_path;

                $this->saveEvaluation($student, $deployment, $teacher, $version, $data, $newTeacherPath, $newPrincipalPath, $current);

                $resubmitted = $wasReturned;

                $update = [
                    'school_grade'                => $data['total'],
                    'remarks'                     => $remarks,
                    'cooperating_teacher_id'      => $teacher->id,
                    'cooperating_teacher_user_id' => $teacher->user_id,
                    'cooperating_teacher_name'    => $teacher->full_name,
                ];

                if ($newPhotoPath) {
                    $update += ['form_photo_path' => $newPhotoPath, 'photo_captured_at' => now()];
                }

                if ($wasReturned) {
                    $update += ['returned_at' => null, 'returned_by' => null, 'return_reason' => null, 'submitted_at' => now()];
                }

                $form->update($update);

                FieldStudySchoolGradeRevision::log($form, $wasReturned ? 'resubmitted_by_teacher' : 'edited_by_teacher', [
                    'old_grade'   => $oldGrade,
                    'new_grade'   => $data['total'],
                    'old_remarks' => $oldRemarks,
                    'new_remarks' => $remarks,
                    'old_photo_path' => $newPhotoPath ? $oldPhoto : null,
                    'new_photo_path' => $newPhotoPath,
                ]);
            });
        } catch (DomainException $e) {
            Storage::disk('local')->delete(array_filter([$newTeacherPath, $newPrincipalPath, $newPhotoPath]));

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Storage::disk('local')->delete(array_filter([$newTeacherPath, $newPrincipalPath, $newPhotoPath]));
            report($e);

            return back()->withInput()
                ->withErrors(['submit' => 'Something went wrong while saving. Please try again.']);
        }

        if ($resubmitted) {
            ActivityLog::record('Resubmitted evaluation form', 'Field Study', "Fixed and resubmitted the evaluation form of {$student->full_name}.", $student);

            return redirect()->route('teacher.field-study.form', $student)
                ->with('success', 'The evaluation form was resubmitted. The Supervising Teacher will check it again.');
        }

        ActivityLog::record('Edited evaluation form', 'Field Study', "Edited the evaluation form of {$student->full_name}.", $student);

        return redirect()->route('teacher.field-study.form', $student)
            ->with('success', 'The evaluation form was updated. The Supervising Teacher will check the new version.');
    }

    /** DELETE /teacher/field-study/{student}  (only while NOT confirmed) */
    public function destroy(Request $request, Student $student)
    {
        $teacher = $request->attributes->get('teacher');
        $this->deploymentFor($teacher, $student);

        try {
            DB::transaction(function () use ($student) {
                $form = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if (! $form || ! $form->submitted_at) {
                    throw new DomainException('There is no submitted form to delete.');
                }

                if ($form->confirmed_at) {
                    throw new DomainException('The Supervising Teacher already confirmed this grade, so it can no longer be deleted.');
                }

                FieldStudySchoolGradeRevision::log($form, 'deleted_by_teacher', [
                    'old_grade'      => $form->school_grade,
                    'old_remarks'    => $form->remarks,
                    'old_photo_path' => $form->form_photo_path,   // file is kept for the audit trail
                ]);

                CtEvaluation::where('student_id', $student->id)->delete();
                $form->delete();
            });
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        ActivityLog::record('Deleted grading form', 'Field Study', "Deleted the school grade of {$student->full_name}.", $student);

        return redirect()->route('teacher.field-study.form', $student)
            ->with('success', 'The grading form was deleted. You can submit a new one.');
    }

    /** GET /teacher/field-study/{student}/photo */
    public function photo(Request $request, Student $student)
    {
        $teacher = $request->attributes->get('teacher');
        $this->deploymentFor($teacher, $student);

        $form = $student->fieldStudySchoolGrade;

        abort_if(! $form || empty($form->form_photo_path), 404);
        abort_unless(Storage::disk('local')->exists($form->form_photo_path), 404);

        return Storage::disk('local')->response($form->form_photo_path);
    }
}
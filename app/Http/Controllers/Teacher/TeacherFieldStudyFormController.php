<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Concerns\DecodesCameraPhoto;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CooperatingTeacher;
use App\Models\Deployment;
use App\Models\FieldStudyFormSchedule;
use App\Models\FieldStudySchoolGrade;
use App\Models\FieldStudySchoolGradeRevision;
use App\Models\Student;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The Cooperating Teacher submits the Field Study school grade (Total Points +
 * photo of the signed form). Can edit or delete until the Supervising Teacher confirms.
 * If the Supervising Teacher returns the form, the teacher fixes it and resubmits.
 * Any Field Study student at the school can be graded, FS1 or FS2.
 */
class TeacherFieldStudyFormController extends Controller
{
    use DecodesCameraPhoto;

    private const DIRECTORY = 'field_study_forms';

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

        return view('teacher.field-study.form', [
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

        $validated = $request->validate([
            'school_grade' => ['required', 'numeric', 'min:0', 'max:100'],
            'remarks'      => ['nullable', 'string', 'max:2000'],
            'photo_data'   => ['required', 'string'],
            'confirm'      => ['accepted'],
        ], [
            'photo_data.required' => 'Please take a photo of the signed grading form using the camera.',
            'confirm.accepted'    => 'Please confirm that the Total Points match the paper form.',
        ]);

        [$binary, $extension] = $this->decodeCameraPhoto($validated['photo_data']);

        $path = self::DIRECTORY . '/' . Str::uuid() . '.' . $extension;
        Storage::disk('local')->put($path, $binary);

        $remarks = filled($validated['remarks'] ?? null) ? trim($validated['remarks']) : null;

        try {
            DB::transaction(function () use ($student, $deployment, $teacher, $validated, $path, $remarks) {
                $existing = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if ($existing?->submitted_at) {
                    throw new DomainException('This form was already submitted.');
                }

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
                        'school_grade'                => $validated['school_grade'],
                        'remarks'                     => $remarks,
                        'form_photo_path'             => $path,
                        'photo_captured_at'           => now(),
                        'submitted_at'                => now(),
                        'returned_at'                 => null,
                        'returned_by'                 => null,
                        'return_reason'               => null,
                    ]
                );

                FieldStudySchoolGradeRevision::log($form, 'submitted', [
                    'new_grade'      => $validated['school_grade'],
                    'new_remarks'    => $remarks,
                    'new_photo_path' => $path,
                ]);
            });
        } catch (DomainException $e) {
            Storage::disk('local')->delete($path);

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            report($e);

            return back()->withInput($request->except('photo_data'))
                ->withErrors(['submit' => 'Something went wrong while saving the form. Please try again.']);
        }

        ActivityLog::record('Submitted grading form', 'Field Study', "Submitted the school grade of {$student->full_name}.", $student);

        return redirect()->route('teacher.field-study.form', $student)
            ->with('success', 'The grading form was submitted. The Supervising Teacher will check it against the photo. You can still edit or delete it until it is confirmed.');
    }

    /** PUT /teacher/field-study/{student}  (only while NOT confirmed; also resubmits a returned form) */
    public function update(Request $request, Student $student)
    {
        $teacher = $request->attributes->get('teacher');
        $this->deploymentFor($teacher, $student);

        $validated = $request->validate([
            'school_grade' => ['required', 'numeric', 'min:0', 'max:100'],
            'remarks'      => ['nullable', 'string', 'max:2000'],
            'photo_data'   => ['nullable', 'string'],
        ]);

        $newPath = null;

        if (filled($validated['photo_data'] ?? null)) {
            [$binary, $extension] = $this->decodeCameraPhoto($validated['photo_data']);
            $newPath = self::DIRECTORY . '/' . Str::uuid() . '.' . $extension;
            Storage::disk('local')->put($newPath, $binary);
        }

        $newGrade    = round((float) $validated['school_grade'], 2);
        $newRemarks  = filled($validated['remarks'] ?? null) ? trim($validated['remarks']) : null;
        $changed     = false;
        $resubmitted = false;

        try {
            DB::transaction(function () use ($student, $teacher, $newGrade, $newRemarks, $newPath, &$changed, &$resubmitted) {
                $form = FieldStudySchoolGrade::where('student_id', $student->id)->lockForUpdate()->first();

                if (! $form || ! $form->submitted_at) {
                    throw new DomainException('There is no submitted form to edit.');
                }

                if ($form->confirmed_at) {
                    throw new DomainException('The Supervising Teacher already confirmed this grade, so it can no longer be edited.');
                }

                $wasReturned = $form->returned_at !== null;

                $oldGrade   = (float) $form->school_grade;
                $oldRemarks = $form->remarks ?: null;
                $oldPath    = $form->form_photo_path;

                // A returned form can be resubmitted even if nothing changed.
                if (! $wasReturned
                    && abs($oldGrade - $newGrade) < 0.005
                    && $oldRemarks === $newRemarks
                    && ! $newPath) {
                    return;
                }

                $changed     = true;
                $resubmitted = $wasReturned;

                $data = [
                    'school_grade'                => $newGrade,
                    'remarks'                     => $newRemarks,
                    'cooperating_teacher_id'      => $teacher->id,
                    'cooperating_teacher_user_id' => $teacher->user_id,
                    'cooperating_teacher_name'    => $teacher->full_name,
                ];

                if ($newPath) {
                    $data['form_photo_path']   = $newPath;
                    $data['photo_captured_at'] = now();
                }

                if ($wasReturned) {
                    $data['returned_at']   = null;
                    $data['returned_by']   = null;
                    $data['return_reason'] = null;
                    $data['submitted_at']  = now();
                }

                $form->update($data);

                // The old photo stays on disk: the history points to it.
                FieldStudySchoolGradeRevision::log(
                    $form,
                    $wasReturned ? 'resubmitted_by_teacher' : 'edited_by_teacher',
                    [
                        'old_grade'      => $oldGrade,
                        'new_grade'      => $newGrade,
                        'old_remarks'    => $oldRemarks,
                        'new_remarks'    => $newRemarks,
                        'old_photo_path' => $newPath ? $oldPath : null,
                        'new_photo_path' => $newPath,
                    ]
                );
            });
        } catch (DomainException $e) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            report($e);

            return back()->withInput($request->except('photo_data'))
                ->withErrors(['submit' => 'Something went wrong while saving. Please try again.']);
        }

        if (! $changed) {
            return back()->with('success', 'Nothing was changed.');
        }

        if ($resubmitted) {
            ActivityLog::record('Resubmitted grading form', 'Field Study', "Fixed and resubmitted the school grade of {$student->full_name}.", $student);

            return redirect()->route('teacher.field-study.form', $student)
                ->with('success', 'The grading form was resubmitted. The Supervising Teacher will check it again.');
        }

        ActivityLog::record('Edited grading form', 'Field Study', "Edited the school grade of {$student->full_name}.", $student);

        return redirect()->route('teacher.field-study.form', $student)
            ->with('success', 'The grading form was updated. The Supervising Teacher will check the new version.');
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
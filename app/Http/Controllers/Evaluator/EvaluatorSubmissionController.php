<?php

namespace App\Http\Controllers\Evaluator;

use App\Http\Controllers\Concerns\DecodesCameraPhoto;
use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Evaluation;
use App\Models\EvaluatorAccessCode;
use App\Models\EvaluatorProfile;
use App\Models\OtherEvaluatorResult;
use App\Models\OtherEvaluatorResultRevision;
use App\Models\Student;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EvaluatorSubmissionController extends Controller
{
    use DecodesCameraPhoto;

    private const IMAGE_DIRECTORY = 'other_evaluator_results';

    private function code(Request $request): EvaluatorAccessCode
    {
        return $request->attributes->get('evaluatorCode');
    }

    private function profile(Request $request): EvaluatorProfile
    {
        return $request->attributes->get('evaluatorProfile');
    }

    /** One row per student this evaluator may grade today, with their own grade. */
    private function rows(EvaluatorAccessCode $code, EvaluatorProfile $profile): Collection
    {
        $open = $code->openStudents();

        $deps = Deployment::with('partnerSchool')
            ->where('program', 'Internship')
            ->whereIn('student_id', $open->pluck('id'))
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')->get()->unique('student_id')->keyBy('student_id');

        $evals   = Evaluation::whereIn('deployment_id', $deps->pluck('id'))->get()->keyBy('deployment_id');
        $results = $profile->results()->get()->keyBy('student_id');

        return $open
            ->sortBy(fn ($s) => $s->last_name . ' ' . $s->first_name)
            ->map(function ($s) use ($deps, $evals, $results) {
                $dep = $deps->get($s->id);

                return [
                    'student'    => $s,
                    'deployment' => $dep,
                    'result'     => $results->get($s->id),
                    'locked'     => $dep ? (bool) optional($evals->get($dep->id))->isLocked() : false,
                ];
            })
            ->values();
    }

    public function form(Request $request)
    {
        $code    = $this->code($request);
        $profile = $this->profile($request);

        if (! $profile->evaluator_type) {
            return redirect()->route('evaluator.profile')->with('info', 'Please choose if you are a University or a Cooperating school evaluator.');
        }

        return view('evaluator.form', [
            'code'    => $code,
            'profile' => $profile,
            'rows'    => $this->rows($code, $profile),
        ]);
    }

    public function student(Request $request, Student $student)
    {
        $code    = $this->code($request);
        $profile = $this->profile($request);

        $row = $this->rows($code, $profile)->first(fn ($r) => $r['student']->id === $student->id);
        abort_unless($row && $row['deployment'], 403, 'You cannot grade this student with this code yet.');

        return view('evaluator.student', [
            'code'     => $code,
            'profile'  => $profile,
            'student'  => $student,
            'existing' => $row['result'],
            'locked'   => $row['locked'],
            'school'   => $row['deployment']->partnerSchool?->school_name,
        ]);
    }

    public function submit(Request $request, Student $student)
    {
        $code    = $this->code($request);
        $profile = $this->profile($request);

        $row = $this->rows($code, $profile)->first(fn ($r) => $r['student']->id === $student->id);
        abort_unless($row && $row['deployment'], 403);

        $existing = $row['result'];

        $validated = $request->validate([
            'final_grade' => ['required', 'numeric', 'min:0', 'max:100'],
            'remarks'     => ['nullable', 'string', 'max:2000'],
            'photo_data'  => [$existing?->grade_image_path ? 'nullable' : 'required', 'string'],
        ], ['photo_data.required' => 'Please take a live photo of the signed grade sheet.']);

        $path = null;

        if (filled($validated['photo_data'] ?? null)) {
            [$binary, $extension] = $this->decodeCameraPhoto($validated['photo_data']);
            $path = self::IMAGE_DIRECTORY . '/' . Str::uuid() . '.' . $extension;
            Storage::disk('public')->put($path, $binary);
        }

        $oldPath    = null;
        $deployment = $row['deployment'];

        try {
            DB::transaction(function () use ($code, $profile, $student, $deployment, $validated, $path, &$oldPath) {
                $evaluation = Evaluation::where('deployment_id', $deployment->id)->lockForUpdate()->first();

                if ($evaluation?->isLocked()) {
                    throw new DomainException('The supervisor already confirmed this student. Ask the coordinator to reopen it if a grade must change.');
                }

                $fresh = EvaluatorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();

                $result = OtherEvaluatorResult::where('evaluator_profile_id', $fresh->id)
                    ->where('student_id', $student->id)->lockForUpdate()->first();

                $data = [
                    'evaluation_id'            => $evaluation?->id,
                    'student_id'               => $student->id,
                    'deployment_id'            => $deployment->id,
                    'evaluator_access_code_id' => $code->id,
                    'evaluator_profile_id'     => $fresh->id,
                    'evaluator_type'           => $fresh->evaluator_type ?? EvaluatorAccessCode::TYPE_SCHOOL,
                    'evaluator_name'           => $fresh->name,
                    'evaluator_role'           => $fresh->role,
                    'evaluator_school'         => $fresh->school,
                    'final_grade'              => $validated['final_grade'],
                    'remarks'                  => filled($validated['remarks'] ?? null) ? trim($validated['remarks']) : null,
                ];

                if ($path) {
                    $data['grade_image_path']  = $path;
                    $data['photo_captured_at'] = now();
                }

                if ($result) {
                    $oldGrade = (float) $result->final_grade;
                    $oldPath  = $path ? $result->grade_image_path : null;

                    $result->update($data);

                    OtherEvaluatorResultRevision::log($result, 'edited_by_evaluator', [
                        'old_grade' => $oldGrade,
                        'new_grade' => $validated['final_grade'],
                        'by'        => $fresh->name,
                    ]);

                    return;
                }

                $result = OtherEvaluatorResult::create($data);

                OtherEvaluatorResultRevision::log($result, 'submitted', [
                    'new_grade' => $validated['final_grade'],
                    'by'        => $fresh->name,
                ]);
            });
        } catch (DomainException $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }

            return redirect()->route('evaluator.form')->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }

            Log::error('Evaluator submission failed: ' . $e->getMessage());

            return back()->withInput($request->except('photo_data'))
                ->withErrors(['submit' => 'Something went wrong while saving. Please try again.']);
        }

        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('evaluator.form')->with('success', "Grade for {$student->full_name} saved.");
    }

    public function done()
    {
        return view('evaluator.done');
    }
}
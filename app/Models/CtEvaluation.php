<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Field Study evaluation form filled in on screen by the Cooperating Teacher, signed by the teacher and the principal. */
class CtEvaluation extends Model
{
    protected $fillable = [
        'student_id', 'deployment_id', 'cooperating_teacher_id', 'ct_form_version_id',
        'evaluated_on', 'grade_level_observed', 'cooperating_school', 'cooperating_teacher_name',
        'student_name', 'program', 'subject_code', 'comment', 'total_points',
        'teacher_signature_path', 'teacher_signed_at',
        'principal_name', 'principal_signature_path', 'principal_signed_at', 'submitted_at',
    ];

    protected $casts = [
        'evaluated_on'        => 'date',
        'total_points'        => 'float',
        'teacher_signed_at'   => 'datetime',
        'principal_signed_at' => 'datetime',
        'submitted_at'        => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function version()
    {
        return $this->belongsTo(CtFormVersion::class, 'ct_form_version_id');
    }

    public function scores()
    {
        return $this->hasMany(CtEvaluationScore::class);
    }

    /** criterion id => points */
    public function pointsByCriterion(): array
    {
        return $this->scores->pluck('points', 'ct_form_criterion_id')->all();
    }

    /** A signature as an inline image, so the printed sheet needs no extra request. */
    public function signatureUri(string $which): ?string
    {
        $path = $which === 'principal' ? $this->principal_signature_path : $this->teacher_signature_path;

        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($path));
    }
}

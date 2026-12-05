<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class OtherEvaluatorResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'evaluator_type',
        'evaluation_id', 'student_id', 'deployment_id',
        'evaluator_access_code_id', 'evaluator_profile_id',
        'evaluator_name', 'evaluator_role', 'evaluator_school',
        'final_grade', 'grade_image_path', 'photo_captured_at', 'remarks',
    ];

    protected $casts = [
        'final_grade'       => 'decimal:2',
        'photo_captured_at' => 'datetime',
    ];

    public function evaluation() { return $this->belongsTo(Evaluation::class); }

    /** "University evaluator" / "Cooperating school evaluator". Old results (no type) count as cooperating school. */
    public function getTypeLabelAttribute(): string
    {
        return EvaluatorAccessCode::typeLabel($this->evaluator_type);
    }
    public function student()    { return $this->belongsTo(Student::class); }
    public function deployment() { return $this->belongsTo(Deployment::class); }
    public function accessCode() { return $this->belongsTo(EvaluatorAccessCode::class, 'evaluator_access_code_id'); }
    public function profile()    { return $this->belongsTo(EvaluatorProfile::class, 'evaluator_profile_id'); }
    public function revisions()  { return $this->hasMany(OtherEvaluatorResultRevision::class)->orderBy('id'); }

    /** The evaluation of this student's deployment. */
    public function currentEvaluation(): ?Evaluation
    {
        return $this->deployment_id
            ? Evaluation::where('deployment_id', $this->deployment_id)->latest('id')->first()
            : $this->evaluation;
    }

   public function getGradeImageUrlAttribute(): ?string
{
    return $this->grade_image_path ? asset('storage/' . $this->grade_image_path) : null;
}
}
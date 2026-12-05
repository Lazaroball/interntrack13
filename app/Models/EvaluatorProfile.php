<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluatorProfile extends Model
{
    protected $fillable = ['evaluator_access_code_id', 'evaluator_type', 'name', 'name_key', 'role', 'school', 'last_login_at'];

    /** "University evaluator" / "Cooperating school evaluator". */
    public function getTypeLabelAttribute(): string
    {
        return EvaluatorAccessCode::typeLabel($this->evaluator_type);
    }

    protected $casts = ['last_login_at' => 'datetime'];

    public static function keyFor(string $name): string
    {
        return mb_substr(mb_strtolower(preg_replace('/\s+/', ' ', trim($name))), 0, 150);
    }

    public function accessCode() { return $this->belongsTo(EvaluatorAccessCode::class, 'evaluator_access_code_id'); }
    public function results()    { return $this->hasMany(OtherEvaluatorResult::class, 'evaluator_profile_id'); }
}
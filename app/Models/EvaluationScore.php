<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One answered question of a supervisor evaluation. */
class EvaluationScore extends Model
{
    protected $fillable = ['evaluation_id', 'evaluation_form_criterion_id', 'score'];

    protected $casts = ['score' => 'decimal:2'];

    public function evaluation() { return $this->belongsTo(Evaluation::class); }

    public function criterion()
    {
        return $this->belongsTo(EvaluationFormCriterion::class, 'evaluation_form_criterion_id');
    }
}

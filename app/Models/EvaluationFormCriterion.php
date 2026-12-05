<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluationFormCriterion extends Model
{
    protected $table = 'evaluation_form_criteria';

    protected $fillable = ['evaluation_form_area_id', 'text', 'sort_order'];

    public function area()
    {
        return $this->belongsTo(EvaluationFormArea::class, 'evaluation_form_area_id');
    }
}

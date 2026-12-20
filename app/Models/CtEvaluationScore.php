<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CtEvaluationScore extends Model
{
    protected $fillable = ['ct_evaluation_id', 'ct_form_criterion_id', 'points'];

    protected $casts = ['points' => 'float'];
}

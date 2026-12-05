<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluationFormArea extends Model
{
    protected $fillable = ['evaluation_form_version_id', 'title', 'sort_order', 'max_score'];

    protected $casts = ['max_score' => 'decimal:2'];

    public function version()
    {
        return $this->belongsTo(EvaluationFormVersion::class, 'evaluation_form_version_id');
    }

    public function criteria()
    {
        return $this->hasMany(EvaluationFormCriterion::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Points of this area = number of questions × max score per question. */
    public function points(): float
    {
        $count = $this->relationLoaded('criteria') ? $this->criteria->count() : $this->criteria()->count();

        return round($count * (float) $this->max_score, 2);
    }
}

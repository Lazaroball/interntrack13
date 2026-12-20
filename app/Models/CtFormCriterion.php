<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row of the Cooperating Teacher evaluation form (a criterion and its points). */
class CtFormCriterion extends Model
{
    protected $fillable = ['ct_form_version_id', 'section', 'name', 'description', 'points', 'sort_order'];

    protected $casts = ['points' => 'integer'];

    public function version()
    {
        return $this->belongsTo(CtFormVersion::class, 'ct_form_version_id');
    }

    /** The description as bullet lines (one per line). */
    public function bullets(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->description))));
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtherEvaluatorResultRevision extends Model
{
    protected $fillable = [
        'other_evaluator_result_id', 'student_id', 'action',
        'old_grade', 'new_grade', 'reason', 'changed_by_name',
    ];

    protected $casts = ['old_grade' => 'decimal:2', 'new_grade' => 'decimal:2'];

    public const LABELS = [
        'submitted'                => 'Submitted by the evaluator',
        'edited_by_evaluator'      => 'Edited by the evaluator',
        'corrected_by_coordinator' => 'Corrected by the coordinator',
        'deleted_by_supervisor'    => 'Deleted by the supervisor',
    ];

    public static function log(OtherEvaluatorResult $r, string $action, array $extra = []): self
    {
        return static::create([
            'other_evaluator_result_id' => $r->id,
            'student_id'                => $r->student_id,
            'action'                    => $action,
            'changed_by_name'           => $extra['by'] ?? auth()->user()?->name ?? $r->evaluator_name,
        ] + collect($extra)->except('by')->all());
    }

    public function getLabelAttribute(): string
    {
        return self::LABELS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }
}
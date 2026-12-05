<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One version of the Internship evaluation form. Supervisors edit a draft,
 * then publish it. The newest published version is used for NEW evaluations;
 * evaluations already started keep the version they were created with.
 * A published version is never changed (only its name can be edited).
 */
class EvaluationFormVersion extends Model
{
    const STATUS_DRAFT     = 'draft';
    const STATUS_PUBLISHED = 'published';

    protected $fillable = ['name', 'status', 'published_at', 'published_by', 'created_by', 'based_on_id'];

    protected $casts = ['published_at' => 'datetime'];

    /* ------------------------------ Relationships ------------------------------ */

    public function areas()
    {
        return $this->hasMany(EvaluationFormArea::class)->orderBy('sort_order')->orderBy('id');
    }

    public function criteria()
    {
        return $this->hasManyThrough(EvaluationFormCriterion::class, EvaluationFormArea::class)
            ->orderBy('evaluation_form_areas.sort_order')
            ->orderBy('evaluation_form_criteria.sort_order')
            ->orderBy('evaluation_form_criteria.id');
    }

    public function evaluations()   { return $this->hasMany(Evaluation::class); }
    public function publishedBy()   { return $this->belongsTo(User::class, 'published_by'); }
    public function createdBy()     { return $this->belongsTo(User::class, 'created_by'); }

    /* ---------------------------------- Scopes --------------------------------- */

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PUBLISHED);
    }

    /** The form used for new evaluations. */
    public static function current(): ?self
    {
        return static::published()->latest('published_at')->latest('id')->first();
    }

    /** The one shared draft (all supervisors edit the same form). */
    public static function draft(): ?self
    {
        return static::where('status', self::STATUS_DRAFT)->latest('id')->first();
    }

    /* ---------------------------------- Helpers -------------------------------- */

    public function isDraft(): bool     { return $this->status === self::STATUS_DRAFT; }
    public function isPublished(): bool { return $this->status === self::STATUS_PUBLISHED; }

    public function isCurrent(): bool
    {
        return $this->isPublished() && static::current()?->id === $this->id;
    }

    /** Areas with their questions, loaded once. */
    public function loadedAreas(): Collection
    {
        return $this->relationLoaded('areas') && $this->areas->every(fn ($a) => $a->relationLoaded('criteria'))
            ? $this->areas
            : $this->load('areas.criteria')->areas;
    }

    /** Every question in display order. */
    public function allCriteria(): Collection
    {
        return $this->loadedAreas()->flatMap(fn ($a) => $a->criteria)->values();
    }

    /** Sum of every area's points (questions × max score). */
    public function totalPoints(): float
    {
        return round($this->loadedAreas()->sum(fn ($a) => $a->points()), 2);
    }

    /** True when the points do not add up to 100 and the total is scaled to 100. */
    public function isScaled(): bool
    {
        $total = $this->totalPoints();

        return $total > 0 && abs($total - 100) > 0.001;
    }

    /** Raw points -> score out of 100. */
    public function scaleTo100(float $raw): float
    {
        $total = $this->totalPoints();

        if ($total <= 0) {
            return 0.0;
        }

        return round($this->isScaled() ? $raw / $total * 100 : $raw, 2);
    }

    /** Copy this version (areas and questions) into a new draft. */
    public function duplicateAsDraft(?int $userId, ?string $name = null): self
    {
        $draft = static::create([
            'name'        => $name ?? $this->name,
            'status'      => self::STATUS_DRAFT,
            'created_by'  => $userId,
            'based_on_id' => $this->id,
        ]);

        foreach ($this->loadedAreas() as $area) {
            $newArea = $draft->areas()->create($area->only(['title', 'sort_order', 'max_score']));

            foreach ($area->criteria as $c) {
                $newArea->criteria()->create($c->only(['text', 'sort_order']));
            }
        }

        return $draft;
    }

    /** Layout for the scoring page (Alpine): which questions belong to which area. */
    public function toScoringLayout(): array
    {
        return [
            'totalPoints' => $this->totalPoints(),
            'scaled'      => $this->isScaled(),
            'areas'       => $this->loadedAreas()->map(fn ($a) => [
                'id'       => $a->id,
                'criteria' => $a->criteria->pluck('id')->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Plain array for the editor (Alpine). */
    public function toEditorArray(): array
    {
        return [
            'name'  => $this->name,
            'areas' => $this->loadedAreas()->map(fn ($a) => [
                'title'     => $a->title,
                'max_score' => (float) $a->max_score,
                'criteria'  => $a->criteria->map(fn ($c) => ['text' => $c->text])->values()->all(),
            ])->values()->all(),
        ];
    }
}

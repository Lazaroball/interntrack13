<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The Cooperating Teacher evaluation form of one school year (version 1, 2, ...).
 * The Coordinator edits it. Once a teacher has used it, an edit makes a new version
 * so forms already filled keep the version they were filled and signed on.
 */
class CtFormVersion extends Model
{
    /** The points of all criteria together. Matches the school grade, which is 0 to 100. */
    public const TOTAL_POINTS = 100;

    public const MAX_CRITERIA = 30;

    protected $fillable = [
        'name', 'status', 'published_at', 'published_by', 'based_on_id',
        'school_year', 'version', 'title', 'subtitle', 'direction',
        'teacher_signature_label', 'principal_signature_label', 'principal_heading', 'created_by',
    ];

    protected $casts = ['published_at' => 'datetime'];

    public function criteria()
    {
        return $this->hasMany(CtFormCriterion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function evaluations()
    {
        return $this->hasMany(CtEvaluation::class);
    }

    public function usedByTeachers(): bool
    {
        return $this->evaluations()->exists();
    }

    public function totalPoints(): int
    {
        return (int) $this->criteria->sum('points');
    }

    /** The default form: the paper form of the Office of the Field Study and Internship. */
    public static function defaults(): array
    {
        return [
            'title'                     => 'EVALUATION FORM',
            'subtitle'                  => 'FIELD STUDY PROGRAM',
            'direction'                 => 'Kindly rate the FS student using the given points in each area.',
            'teacher_signature_label'   => 'Cooperating Teacher Signature Over Printed Name',
            'principal_signature_label' => 'Cooperating Principal Signature Over Printed Name',
            'principal_heading'         => 'Checked & Approved:',
            'criteria'                  => [
                ['section' => null, 'name' => 'I. Attendance/Punctuality', 'points' => 40,
                    'description' => "The FS Student was able to attend all the required days of deployment and able to present himself/ herself on time."],
                ['section' => 'II. Competency Performance', 'name' => 'Attitude', 'points' => 10,
                    'description' => 'Has shown good attitude towards students, cooperating teachers, and other school personnel.'],
                ['section' => 'II. Competency Performance', 'name' => 'Initiative', 'points' => 10,
                    'description' => 'Has the ability to assess and initiate things independently in a classroom setting.'],
                ['section' => 'II. Competency Performance', 'name' => 'Personality/Neatness', 'points' => 10,
                    'description' => 'Has the ability to present himself professionally through wearing proper dress code at all times.'],
                ['section' => 'II. Competency Performance', 'name' => 'Adaptability', 'points' => 10,
                    'description' => 'Has the ability to adjust to new conditions/situation such as school environment, diversity of learners, and other school personnel.'],
                ['section' => 'II. Competency Performance', 'name' => 'Communication', 'points' => 10,
                    'description' => 'Communicates professionally with learners, teachers, school personnel, and stakeholders.'],
                ['section' => 'II. Competency Performance', 'name' => 'Readiness', 'points' => 10,
                    'description' => "Possesses basic knowledge on classroom management\nCooperates in different school/ classroom activities\nAssists Cooperating Teachers in different assigned task"],
            ],
        ];
    }

    /* ------------------------------ Versions ------------------------------ */

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public function scopePublished($q)
    {
        return $q->where('status', self::STATUS_PUBLISHED);
    }

    public function isDraft(): bool     { return $this->status === self::STATUS_DRAFT; }
    public function isPublished(): bool { return $this->status === self::STATUS_PUBLISHED; }

    public function publishedBy() { return $this->belongsTo(User::class, 'published_by'); }
    public function createdBy()   { return $this->belongsTo(User::class, 'created_by'); }

    /** The form used for new evaluations: the published version with the newest published_at. */
    public static function current(): ?self
    {
        return static::with('criteria')->published()->latest('published_at')->latest('id')->first();
    }

    /** The one shared draft (all supervisors edit the same form). */
    public static function draft(): ?self
    {
        return static::with('criteria')->where('status', self::STATUS_DRAFT)->latest('id')->first();
    }

    public function isCurrent(): bool
    {
        return $this->isPublished() && static::current()?->id === $this->id;
    }

    /** The form in use. The first time, the paper form is published as the starting form. */
    public static function currentOrDefault(): self
    {
        if ($current = static::current()) {
            return $current;
        }

        $defaults = static::defaults();

        $form = static::create([
            'name'         => 'Evaluation Form',
            'status'       => self::STATUS_PUBLISHED,
            'published_at' => now()->startOfSecond(),
        ] + collect($defaults)->except('criteria')->all());

        static::addCriteria($form, $defaults['criteria']);

        return $form->load('criteria');
    }

    /** The fields an editor shows, as arrays. */
    public function toEditorArray(): array
    {
        return [
            'title'                     => $this->title,
            'subtitle'                  => $this->subtitle,
            'direction'                 => $this->direction,
            'teacher_signature_label'   => $this->teacher_signature_label,
            'principal_heading'         => $this->principal_heading,
            'principal_signature_label' => $this->principal_signature_label,
            'criteria'                  => $this->criteria->map->only(['section', 'name', 'description', 'points'])->all(),
        ];
    }

    /** Copy this version (header and criteria) into a new draft. */
    public function duplicateAsDraft(?int $userId, ?string $name = null): self
    {
        $draft = static::create(['name' => $name ?? $this->name, 'status' => self::STATUS_DRAFT, 'created_by' => $userId, 'based_on_id' => $this->id]
            + collect($this->toEditorArray())->except('criteria')->all());

        static::addCriteria($draft, $this->toEditorArray()['criteria']);

        return $draft->load('criteria');
    }

    /** Replace the header and the criteria (a draft has no evaluations, so this is safe). */
    public function replaceContent(array $data): void
    {
        $this->update(collect($data)->except('criteria')->all());
        $this->criteria()->delete();
        static::addCriteria($this, $data['criteria']);
        $this->unsetRelation('criteria');
    }

    public static function addCriteria(self $form, array $criteria): void
    {
        foreach (array_values($criteria) as $i => $row) {
            $form->criteria()->create([
                'section'     => filled($row['section'] ?? null) ? trim($row['section']) : null,
                'name'        => trim((string) ($row['name'] ?? '')),
                'description' => filled($row['description'] ?? null) ? trim($row['description']) : null,
                'points'      => (int) ($row['points'] ?? 0),
                'sort_order'  => $i,
            ]);
        }
    }

    /**
     * The rows for display: standalone criteria and sections with their criteria.
     * Consecutive criteria with the same section are grouped; points of a section are added up.
     *
     * @return Collection<int,array{section:?string,points:int,items:Collection}>
     */
    public function blocks(): Collection
    {
        $blocks = [];

        foreach ($this->criteria as $criterion) {
            $i = count($blocks) - 1;

            if ($criterion->section !== null && $i >= 0 && $blocks[$i]['section'] === $criterion->section) {
                $blocks[$i]['items'][] = $criterion;
                $blocks[$i]['points'] += $criterion->points;
                continue;
            }

            $blocks[] = ['section' => $criterion->section, 'points' => $criterion->points, 'items' => [$criterion]];
        }

        return collect($blocks)->map(fn ($b) => ['items' => collect($b['items'])] + $b);
    }
}

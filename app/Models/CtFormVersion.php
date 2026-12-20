<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        'school_year', 'version', 'title', 'subtitle', 'direction',
        'teacher_signature_label', 'principal_signature_label', 'principal_heading', 'created_by',
    ];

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

    /** The latest version of a school year, or null. */
    public static function latestFor(string $schoolYear): ?self
    {
        return static::with('criteria')->where('school_year', $schoolYear)->orderByDesc('version')->first();
    }

    /**
     * The form to use for a school year. A new school year starts from a copy of the last form
     * that was used before it (or the paper form the first time).
     */
    public static function currentFor(string $schoolYear): self
    {
        if ($existing = static::latestFor($schoolYear)) {
            return $existing;
        }

        $previous = static::with('criteria')->where('school_year', '<', $schoolYear)
            ->orderByDesc('school_year')->orderByDesc('version')->first();

        $data = $previous
            ? [
                'title'                     => $previous->title,
                'subtitle'                  => $previous->subtitle,
                'direction'                 => $previous->direction,
                'teacher_signature_label'   => $previous->teacher_signature_label,
                'principal_signature_label' => $previous->principal_signature_label,
                'principal_heading'         => $previous->principal_heading,
                'criteria'                  => $previous->criteria->map->only(['section', 'name', 'description', 'points'])->all(),
            ]
            : static::defaults();

        return static::build($schoolYear, 1, $data, null);
    }

    /**
     * Save the Coordinator's edit. Nobody used the form yet: change it in place.
     * Used already: save it as the next version, and old forms keep the old one.
     *
     * @param  array $data title, subtitle, direction, labels, criteria[ [section,name,description,points], ... ]
     */
    public static function saveEdit(string $schoolYear, array $data, ?int $userId): self
    {
        $current = static::currentFor($schoolYear);

        return DB::transaction(function () use ($current, $schoolYear, $data, $userId) {
            if ($current->usedByTeachers()) {
                return static::build($schoolYear, $current->version + 1, $data, $userId);
            }

            $current->update(collect($data)->except('criteria')->all() + ['created_by' => $userId]);
            $current->criteria()->delete();
            static::addCriteria($current, $data['criteria']);

            return $current->fresh('criteria');
        });
    }

    private static function build(string $schoolYear, int $version, array $data, ?int $userId): self
    {
        return DB::transaction(function () use ($schoolYear, $version, $data, $userId) {
            $form = static::create(collect($data)->except('criteria')->all() + [
                'school_year' => $schoolYear,
                'version'     => $version,
                'created_by'  => $userId,
            ]);

            static::addCriteria($form, $data['criteria']);

            return $form->load('criteria');
        });
    }

    private static function addCriteria(self $form, array $criteria): void
    {
        foreach (array_values($criteria) as $i => $row) {
            $form->criteria()->create([
                'section'     => filled($row['section'] ?? null) ? trim($row['section']) : null,
                'name'        => trim($row['name']),
                'description' => filled($row['description'] ?? null) ? trim($row['description']) : null,
                'points'      => (int) $row['points'],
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

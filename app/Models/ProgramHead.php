<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ProgramHead extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'employee_number',
        'first_name',
        'middle_name',
        'last_name',
        'program_title',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Programs (what this head owns)
    |--------------------------------------------------------------------------
    */

    public function programs()
    {
        return $this->hasMany(ProgramHeadProgram::class);
    }

    /** ['BPED', 'BSED ENGLISH', ...] uppercase, same format as students.program. */
    public function programList(): array
    {
        return $this->programs
            ->pluck('program')
            ->map(fn ($p) => strtoupper($p))
            ->values()
            ->all();
    }

    /** "BPE, BPED" for display. */
    public function programString(): string
    {
        return implode(', ', $this->programList());
    }

    public function handlesProgram(?string $program): bool
    {
        return $program !== null
            && in_array(strtoupper(trim($program)), $this->programList(), true);
    }

    /**
     * Every student in this head's programs.
     * All Program Head queries should start here so one head can never
     * reach another head's students (an empty list matches nobody).
     */
    public function studentsQuery()
    {
        return Student::query()->whereIn('students.program', $this->programList());
    }

    /** Make the stored programs exactly match $programs (uppercase values). */
    public function syncPrograms(array $programs): void
    {
        DB::transaction(function () use ($programs) {
            $this->programs()->whereNotIn('program', $programs)->delete();

            foreach ($programs as $program) {
                $this->programs()->firstOrCreate(['program' => $program]);
            }
        });

        $this->unsetRelation('programs');
    }

    /*
    |--------------------------------------------------------------------------
    | Program catalog (config/programs.php) for the admin form
    |--------------------------------------------------------------------------
    | The group labels are only headings and title suggestions. They are never
    | stored as permissions.
    */

    /** [['label' => 'Human Kinetics', 'programs' => [['value' => 'BPED', 'label' => 'BPED'], ...]], ...] */
    public static function catalog(): array
    {
        return collect(config('programs.groups', []))
            ->map(fn ($group) => [
                'label'    => $group['label'],
                'programs' => collect($group['programs'])
                    ->map(fn ($p) => ['value' => strtoupper($p), 'label' => $p])
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /** Every allowed program value (uppercase). */
    public static function allPrograms(): array
    {
        return collect(self::catalog())
            ->pluck('programs')
            ->flatten(1)
            ->pluck('value')
            ->unique()
            ->values()
            ->all();
    }

    /*
    |--------------------------------------------------------------------------
    | Old course-code API (kept so pages that are not updated yet keep working)
    |--------------------------------------------------------------------------
    | These now return the PROGRAM list. The old table is no longer used.
    */

    public function courseCodes()
    {
        return $this->hasMany(ProgramHeadCourseCode::class);
    }

    public function courseCodeList(): array
    {
        return $this->programList();
    }

    public function courseCodeString(): string
    {
        return $this->programString();
    }

    public function handlesCourseCode(?string $code): bool
    {
        return $this->handlesProgram($code);
    }

    public function getFullNameAttribute(): string
    {
        return trim(
            $this->first_name . ' ' .
            ($this->middle_name ? $this->middle_name . ' ' : '') .
            $this->last_name
        );
    }
}
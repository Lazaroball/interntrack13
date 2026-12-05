<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Supervising Teacher: exactly one per program.
 *  - Field Study 1 and 2: grades activities and confirms / returns the Cooperating Teacher form.
 *  - Internship: view only.
 * Only sees students of their own programs.
 */
class SupervisingTeacher extends Model
{
    protected $fillable = ['user_id', 'first_name', 'middle_name', 'last_name', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function programs()
    {
        return $this->hasMany(SupervisingTeacherProgram::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    /** ['BSED ENGLISH', ...] uppercase, same format as students.program. */
    public function programList(): array
    {
        return $this->programs->pluck('program')->map(fn ($p) => strtoupper($p))->values()->all();
    }

    public function programString(): string
    {
        return implode(', ', $this->programList());
    }

    public function handlesProgram(?string $program): bool
    {
        return $program !== null && in_array(strtoupper(trim($program)), $this->programList(), true);
    }

    public function handles(Student $student): bool
    {
        return $this->handlesProgram($student->program);
    }

    /** Every student in this teacher's programs (an empty list matches nobody). */
    public function studentsQuery()
    {
        return Student::query()->whereIn('students.program', $this->programList());
    }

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

    /** The Supervising Teacher of a student's program, if any. */
    public static function forProgram(?string $program): ?self
    {
        if ($program === null || trim($program) === '') {
            return null;
        }

        return static::whereHas('programs', fn ($q) => $q->where('program', strtoupper(trim($program))))
            ->where('status', true)
            ->first();
    }
}

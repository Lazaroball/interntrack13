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
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function courseCodes()
    {
        return $this->hasMany(ProgramHeadCourseCode::class);
    }

    /** ['C234', 'C235', ...] */
    public function courseCodeList(): array
    {
        return $this->courseCodes->pluck('course_code')->all();
    }

    /** "C234, C235" for display. */
    public function courseCodeString(): string
    {
        return implode(', ', $this->courseCodeList());
    }

    public function handlesCourseCode(?string $code): bool
    {
        return $code !== null
            && in_array(strtoupper(trim($code)), $this->courseCodeList(), true);
    }

    /**
     * Every student in this head's course codes.
     * All Program Head queries should start here so one head can never
     * reach another head's students (an empty list matches nobody).
     */
    public function studentsQuery()
    {
        return Student::query()->whereIn('course_code', $this->courseCodeList());
    }

    /** Make the stored codes exactly match $codes. */
    public function syncCourseCodes(array $codes): void
    {
        DB::transaction(function () use ($codes) {
            $this->courseCodes()->whereNotIn('course_code', $codes)->delete();

            foreach ($codes as $code) {
                $this->courseCodes()->firstOrCreate(['course_code' => $code]);
            }
        });

        $this->unsetRelation('courseCodes');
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
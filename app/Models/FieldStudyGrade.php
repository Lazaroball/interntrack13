<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FieldStudyGrade extends Model
{
    use HasFactory;

    public const RESULT_PASSED = 'passed';
    public const RESULT_FAILED = 'failed';

    protected $fillable = [
        'student_id',
        'level',
        'grade',            // university half (coordinator)
        'school_grade',     // school half (CT form, FS2 only)
        'final_grade',
        'passing_grade',
        'result',
        'remarks',
        'graded_by',
        'graded_at',
    ];

    protected $casts = [
        'level'         => 'integer',
        'grade'         => 'decimal:2',
        'school_grade'  => 'decimal:2',
        'final_grade'   => 'decimal:2',
        'passing_grade' => 'decimal:2',
        'graded_at'     => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function gradedBy()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function getLevelLabelAttribute(): string
    {
        return 'Field Study ' . $this->level;
    }

    public function getResultLabelAttribute(): ?string
    {
        return match ($this->result) {
            self::RESULT_PASSED => 'Passed',
            self::RESULT_FAILED => 'Failed',
            default             => null,
        };
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProgramHeadCourseCode extends Model
{
    protected $fillable = ['program_head_id', 'course_code'];

    public function programHead()
    {
        return $this->belongsTo(ProgramHead::class);
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupervisingTeacherProgram extends Model
{
    protected $fillable = ['supervising_teacher_id', 'program'];

    public function supervisingTeacher()
    {
        return $this->belongsTo(SupervisingTeacher::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One block change of one student: who, when, from where, why. */
class StudentBlockChange extends Model
{
    protected $fillable = ['student_id', 'old_block', 'new_block', 'changed_by', 'by_admin', 'reason'];

    protected $casts = ['by_admin' => 'boolean'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

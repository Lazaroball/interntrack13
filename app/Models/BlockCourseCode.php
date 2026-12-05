<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One course code of one block for one stage, e.g. BPED Block 1 Field Study 1 = C211. */
class BlockCourseCode extends Model
{
    protected $fillable = ['program_block_id', 'stage_key', 'course_code'];

    public function block()
    {
        return $this->belongsTo(ProgramBlock::class, 'program_block_id');
    }
}

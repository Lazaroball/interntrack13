<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProgramHeadProgram extends Model
{
    protected $fillable = ['program_head_id', 'program'];

    public function programHead()
    {
        return $this->belongsTo(ProgramHead::class);
    }
}
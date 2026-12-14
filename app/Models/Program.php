<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A program (course) the admin manages, e.g. BPED. The code never changes once it is created. */
class Program extends Model
{
    protected $fillable = ['code', 'name', 'group_label', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean'];

    /** "bsed  english" -> "BSED ENGLISH" (same format as students.program). */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', (string) $code)));
    }

    /** How many places use this program. A used program can be switched off but not deleted. */
    public function usage(): array
    {
        return [
            'students'            => Student::withoutGlobalScopes()->where('program', $this->code)->count(),
            'program heads'       => ProgramHeadProgram::where('program', $this->code)->count(),
            'supervising teachers' => SupervisingTeacherProgram::where('program', $this->code)->count(),
            'blocks'              => ProgramBlock::where('program', $this->code)->count(),
        ];
    }

    public function inUse(): bool
    {
        return array_sum($this->usage()) > 0;
    }
}

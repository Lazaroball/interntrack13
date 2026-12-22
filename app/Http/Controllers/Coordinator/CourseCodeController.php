<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\ProgramBlock;
use App\Models\ProgramHeadProgram;
use App\Models\SupervisingTeacherProgram;

/** Coordinator: every course code with its program, block, stage and the people who own it (read only). */
class CourseCodeController extends Controller
{
    public function index()
    {
        $teachers = SupervisingTeacherProgram::with('supervisingTeacher')->get()
            ->mapWithKeys(fn ($r) => [strtoupper($r->program) => $r->supervisingTeacher?->full_name]);

        $heads = ProgramHeadProgram::with('programHead')->get()
            ->mapWithKeys(fn ($r) => [strtoupper($r->program) => $r->programHead?->full_name ?? null]);

        $blocks = ProgramBlock::with('courseCodes')->get()
            ->sort(fn ($a, $b) => strnatcasecmp($a->program . ' ' . $a->name, $b->program . ' ' . $b->name))
            ->groupBy('program');

        $programs = $blocks->map(fn ($rows, $program) => [
            'program' => $program,
            'teacher' => $teachers[strtoupper($program)] ?? null,
            'head'    => $heads[strtoupper($program)] ?? null,
            'blocks'  => $rows->map(fn ($b) => [
                'name'  => $b->name,
                'codes' => $b->courseCodes->pluck('course_code', 'stage_key')->all(),
            ])->values()->all(),
        ])->values();

        return view('coordinator.course-codes.index', ['programs' => $programs, 'stages' => ProgramBlock::stages()]);
    }
}

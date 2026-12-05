<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blocks belong to a PROGRAM (added by the admin on the Program Head account).
 * A course code belongs to one block and one stage (Field Study 1, Field Study 2,
 * Internship) and is assigned by the admin on the Supervising Teacher account.
 *   BPED, Block 1, field_study_1 = C211
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_blocks', function (Blueprint $t) {
            $t->id();
            $t->string('program', 100);   // UPPERCASE, same format as students.program
            $t->string('name', 20);       // "1", "2", "A" ...
            $t->timestamps();

            $t->unique(['program', 'name']);
        });

        Schema::create('block_course_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_block_id')->constrained('program_blocks')->cascadeOnDelete();
            $t->string('stage_key', 20);      // field_study_1 | field_study_2 | internship
            $t->string('course_code', 20)->unique();
            $t->timestamps();

            $t->unique(['program_block_id', 'stage_key']);
        });

        // Students already have a block (picked on their profile). Keep those blocks valid.
        if (Schema::hasColumn('students', 'block')) {
            DB::table('students')
                ->whereNotNull('block')->where('block', '!=', '')
                ->whereNotNull('program')->where('program', '!=', '')
                ->select('program', 'block')->distinct()->get()
                ->each(fn ($row) => DB::table('program_blocks')->insertOrIgnore([
                    'program'    => strtoupper(trim($row->program)),
                    'name'       => strtoupper(trim($row->block)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('block_course_codes');
        Schema::dropIfExists('program_blocks');
    }
};

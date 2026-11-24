<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_head_course_codes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('program_head_id')
                ->constrained('program_heads')
                ->cascadeOnDelete();

            // A code belongs to exactly one Program Head.
            $table->string('course_code', 20)->unique();

            $table->timestamps();
        });

        // Keep the single code each existing Program Head already has.
        DB::table('program_heads')
            ->whereNotNull('course_code')
            ->where('course_code', '!=', '')
            ->get()
            ->each(fn ($head) => DB::table('program_head_course_codes')->insertOrIgnore([
                'program_head_id' => $head->id,
                'course_code'     => strtoupper(trim($head->course_code)),
                'created_at'      => now(),
                'updated_at'      => now(),
            ]));

        Schema::table('program_heads', function (Blueprint $table) {
            $table->dropIndex(['course_code']);
            $table->dropColumn('course_code');
        });
    }

    public function down(): void
    {
        Schema::table('program_heads', function (Blueprint $table) {
            $table->string('course_code', 20)->nullable()->index();
        });

        DB::table('program_head_course_codes')
            ->orderBy('id')
            ->get()
            ->unique('program_head_id')
            ->each(fn ($row) => DB::table('program_heads')
                ->where('id', $row->program_head_id)
                ->update(['course_code' => $row->course_code]));

        Schema::dropIfExists('program_head_course_codes');
    }
};
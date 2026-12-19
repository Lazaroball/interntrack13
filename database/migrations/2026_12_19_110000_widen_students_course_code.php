<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A program added on the Admin Programs page can have a long name, for example
 * "BACHELOR OF PHYSICAL EDUCATION (BPED)". The student's course_code was only 20 characters long,
 * so adding a student of that program failed (the Excel import too).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('course_code', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Intentionally empty: shortening it again could cut off saved values.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The ONE current semester the admin sets for everyone (a single row). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('term_settings', function (Blueprint $t) {
            $t->id();
            $t->string('school_year', 20);
            $t->string('semester', 20);           // 1st Semester | 2nd Semester
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_settings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The admin's Field Study and Internship dates for a school year.
 * Coordinator stage dates must stay inside these. One week after the end date the stage closes
 * and the students who finished it are archived (closed_at records that this happened).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('term_windows', function (Blueprint $t) {
            $t->id();
            $t->string('school_year', 9);
            $t->string('stage', 20);              // Field Study | Internship
            $t->date('start_date');
            $t->date('end_date');
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['school_year', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_windows');
    }
};

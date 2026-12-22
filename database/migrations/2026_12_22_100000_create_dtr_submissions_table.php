<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Daily Time Record (DTR) a Cooperating Teacher signs and submits for one student and stage.
     * Once it is confirmed, the student's hours of that stage are validated.
     */
    public function up(): void
    {
        Schema::create('dtr_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 20);                                   // Field Study | Internship
            $table->foreignId('partner_school_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cooperating_teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('cooperating_teacher_user_id')->nullable();
            $table->string('cooperating_teacher_name')->nullable();

            // What the teacher signed for: the counted hours at the moment of signing.
            $table->decimal('total_hours', 8, 2)->default(0);
            $table->unsignedSmallInteger('days')->default(0);

            $table->string('teacher_signature_path')->nullable();          // drawn signature (private PNG)
            $table->string('form_photo_path')->nullable();                 // photo of the paper DTR signed by hand
            $table->timestamp('photo_captured_at')->nullable();
            $table->timestamp('submitted_at')->nullable();

            $table->timestamp('confirmed_at')->nullable();                 // checked: the hours are validated
            $table->string('confirmed_by_name')->nullable();
            $table->string('confirmed_by_role', 30)->nullable();           // supervising_teacher | coordinator
            $table->decimal('validated_hours', 8, 2)->nullable();          // the total at the time of the check

            $table->timestamp('returned_at')->nullable();
            $table->string('return_reason', 500)->nullable();
            $table->string('returned_by_name')->nullable();

            $table->timestamps();

            $table->unique(['student_id', 'stage']);
            $table->index(['stage', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtr_submissions');
    }
};

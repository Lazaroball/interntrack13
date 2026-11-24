<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Cooperating Teacher grading form (one per student, at the finals).
        Schema::create('field_study_school_grades', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('deployment_id')->nullable()->constrained('deployments')->nullOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('supervisors')->nullOnDelete();

            // Reserved for CT accounts (still in development). No FK on purpose.
            $table->unsignedBigInteger('cooperating_teacher_user_id')->nullable();

            $table->string('cooperating_teacher_name');
            $table->string('cooperating_school')->nullable();
            $table->string('principal_name')->nullable();

            $table->decimal('school_grade', 5, 2);            // 0 - 100
            $table->boolean('ct_signed')->default(false);
            $table->boolean('principal_approved')->default(false);

            // Photo of the signed paper form (private disk).
            $table->string('form_photo_path')->nullable();
            $table->timestamp('photo_captured_at')->nullable();

            $table->text('remarks')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique('student_id');
        });

        Schema::table('field_study_grades', function (Blueprint $table) {
            $table->decimal('school_grade', 5, 2)->nullable()->after('grade');
            $table->decimal('final_grade', 5, 2)->nullable()->after('school_grade');
            $table->decimal('passing_grade', 5, 2)->default(75)->after('final_grade');
            $table->enum('result', ['passed', 'failed'])->nullable()->after('passing_grade');
        });
    }

    public function down(): void
    {
        Schema::table('field_study_grades', function (Blueprint $table) {
            $table->dropColumn(['school_grade', 'final_grade', 'passing_grade', 'result']);
        });

        Schema::dropIfExists('field_study_school_grades');
    }
};
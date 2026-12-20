<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Cooperating Teacher's Field Study evaluation form, on screen.
 *
 *  - ct_form_versions / ct_form_criteria: the form the Coordinator makes and edits, one set per school year.
 *    A change after teachers already used it makes a new version, so signed forms keep what they were signed on.
 *  - ct_evaluations / ct_evaluation_scores: one filled form per student (draft until submitted),
 *    with the Cooperating Teacher's and the Principal's drawn signatures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ct_form_versions', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 9);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('title', 150);
            $table->string('subtitle', 150)->nullable();
            $table->text('direction')->nullable();
            $table->string('teacher_signature_label', 150);
            $table->string('principal_signature_label', 150);
            $table->string('principal_heading', 100)->default('Checked & Approved:');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_year', 'version']);
        });

        Schema::create('ct_form_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ct_form_version_id')->constrained()->cascadeOnDelete();
            $table->string('section', 150)->nullable();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('points');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('ct_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('cooperating_teacher_id')->nullable();
            $table->foreignId('ct_form_version_id')->constrained();
            $table->date('evaluated_on')->nullable();
            $table->string('grade_level_observed', 100)->nullable();
            $table->string('cooperating_school', 255)->nullable();
            $table->string('cooperating_teacher_name', 255)->nullable();
            $table->string('student_name', 255)->nullable();
            $table->string('program', 255)->nullable();
            $table->string('subject_code', 50)->nullable();
            $table->text('comment')->nullable();
            $table->decimal('total_points', 6, 2)->default(0);
            $table->string('teacher_signature_path')->nullable();
            $table->timestamp('teacher_signed_at')->nullable();
            $table->string('principal_name', 255)->nullable();
            $table->string('principal_signature_path')->nullable();
            $table->timestamp('principal_signed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique('student_id');
        });

        Schema::create('ct_evaluation_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ct_evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ct_form_criterion_id')->constrained('ct_form_criteria')->cascadeOnDelete();
            $table->decimal('points', 6, 2)->default(0);
            $table->timestamps();

            $table->unique(['ct_evaluation_id', 'ct_form_criterion_id'], 'ct_scores_eval_criterion_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ct_evaluation_scores');
        Schema::dropIfExists('ct_evaluations');
        Schema::dropIfExists('ct_form_criteria');
        Schema::dropIfExists('ct_form_versions');
    }
};

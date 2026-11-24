<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // My earlier per-school tables are replaced by your original tables.
        foreach (['demo_grade_revisions', 'demo_grades', 'demo_evaluator_codes', 'internship_demo_schedules'] as $t) {
            Schema::dropIfExists($t);
        }

        // Results and codes can exist before the supervisor starts the evaluation.
        DB::statement('ALTER TABLE evaluator_access_codes MODIFY evaluation_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE other_evaluator_results MODIFY evaluation_id BIGINT UNSIGNED NULL');

        Schema::table('evaluator_access_codes', function (Blueprint $t) {
            if (! Schema::hasColumn('evaluator_access_codes', 'program'))          $t->string('program')->nullable();
            if (! Schema::hasColumn('evaluator_access_codes', 'block'))            $t->string('block', 50)->nullable();
            if (! Schema::hasColumn('evaluator_access_codes', 'partner_school_id')) $t->unsignedBigInteger('partner_school_id')->nullable();
            if (! Schema::hasColumn('evaluator_access_codes', 'evaluator_name'))   $t->string('evaluator_name')->nullable();
            if (! Schema::hasColumn('evaluator_access_codes', 'evaluator_role'))   $t->string('evaluator_role', 100)->nullable();
            if (! Schema::hasColumn('evaluator_access_codes', 'evaluator_school')) $t->string('evaluator_school')->nullable();
        });

        Schema::table('other_evaluator_results', function (Blueprint $t) {
            if (! Schema::hasColumn('other_evaluator_results', 'student_id'))        $t->unsignedBigInteger('student_id')->nullable()->index();
            if (! Schema::hasColumn('other_evaluator_results', 'deployment_id'))     $t->unsignedBigInteger('deployment_id')->nullable()->index();
            if (! Schema::hasColumn('other_evaluator_results', 'evaluator_school'))  $t->string('evaluator_school')->nullable();
        });

        Schema::table('evaluations', function (Blueprint $t) {
            if (! Schema::hasColumn('evaluations', 'coordinator_confirmed_at')) $t->timestamp('coordinator_confirmed_at')->nullable();
            if (! Schema::hasColumn('evaluations', 'coordinator_confirmed_by')) $t->unsignedBigInteger('coordinator_confirmed_by')->nullable();
            if (! Schema::hasColumn('evaluations', 'reopened_at'))              $t->timestamp('reopened_at')->nullable();
            if (! Schema::hasColumn('evaluations', 'reopen_reason'))            $t->text('reopen_reason')->nullable();
            if (! Schema::hasColumn('evaluations', 'demo_average'))             $t->decimal('demo_average', 5, 2)->nullable();
            if (! Schema::hasColumn('evaluations', 'activities_grade'))         $t->decimal('activities_grade', 5, 2)->nullable();
        });

        // Which students a code may grade.
        Schema::create('evaluator_access_code_students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('evaluator_access_code_id')->constrained('evaluator_access_codes')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['evaluator_access_code_id', 'student_id'], 'eacs_code_student_unique');
        });

        // History of evaluator grades (kept even if a result is deleted).
        Schema::create('other_evaluator_result_revisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('other_evaluator_result_id')->nullable()->index();
            $t->unsignedBigInteger('student_id')->index();
            $t->string('action', 40);
            $t->decimal('old_grade', 5, 2)->nullable();
            $t->decimal('new_grade', 5, 2)->nullable();
            $t->text('reason')->nullable();
            $t->string('changed_by_name')->nullable();
            $t->timestamps();
        });

        // Link old results and codes to their students.
        DB::statement('UPDATE other_evaluator_results r JOIN evaluations e ON e.id = r.evaluation_id
                       SET r.student_id = e.student_id, r.deployment_id = e.deployment_id WHERE r.student_id IS NULL');

        DB::statement('INSERT IGNORE INTO evaluator_access_code_students (evaluator_access_code_id, student_id, created_at, updated_at)
                       SELECT c.id, e.student_id, NOW(), NOW() FROM evaluator_access_codes c JOIN evaluations e ON e.id = c.evaluation_id');

        // Evaluations the supervisor already confirmed stay passable.
        DB::statement('UPDATE evaluations SET coordinator_confirmed_at = confirmed_at
                       WHERE confirmed_at IS NOT NULL AND coordinator_confirmed_at IS NULL');

        Schema::table('other_evaluator_results', function (Blueprint $t) {
            $t->unique(['evaluator_access_code_id', 'student_id'], 'oer_code_student_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('other_evaluator_result_revisions');
        Schema::dropIfExists('evaluator_access_code_students');
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internship_demo_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_school_id')->constrained('partner_schools')->cascadeOnDelete();
            $t->string('school_year', 20)->default('');
            $t->date('demo_date');
            $t->time('demo_time')->nullable();
            $t->foreignId('supervisor_id')->nullable()->constrained('supervisors')->nullOnDelete();
            $t->timestamps();
            $t->unique(['partner_school_id', 'school_year']);
        });

        Schema::create('demo_evaluator_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('demo_schedule_id')->constrained('internship_demo_schedules')->cascadeOnDelete();
            $t->foreignId('supervisor_id')->nullable()->constrained('supervisors')->nullOnDelete();
            $t->string('label', 100)->nullable();
            $t->string('code_hash')->unique();
            $t->string('code_hint', 10)->nullable();
            $t->string('evaluator_name')->nullable();
            $t->string('evaluator_role', 100)->nullable();
            $t->string('evaluator_school')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('last_login_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('demo_grades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('demo_schedule_id')->constrained('internship_demo_schedules')->cascadeOnDelete();
            $t->foreignId('evaluator_code_id')->nullable()->constrained('demo_evaluator_codes')->nullOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('deployment_id')->nullable()->constrained('deployments')->nullOnDelete();
            $t->string('evaluator_name');
            $t->string('evaluator_role', 100)->nullable();
            $t->string('evaluator_school')->nullable();
            $t->decimal('grade', 5, 2);
            $t->string('grade_image_path')->nullable();
            $t->timestamp('photo_captured_at')->nullable();
            $t->text('remarks')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->foreignId('confirmed_by')->nullable()->constrained('coordinators')->nullOnDelete();
            $t->timestamps();
            $t->unique(['evaluator_code_id', 'student_id']);
        });

        Schema::create('demo_grade_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('demo_grade_id')->nullable()->constrained('demo_grades')->nullOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('action', 40);
            $t->decimal('old_grade', 5, 2)->nullable();
            $t->decimal('new_grade', 5, 2)->nullable();
            $t->text('reason')->nullable();
            $t->string('changed_by_name')->nullable();
            $t->timestamps();
        });

        // submitted_at = supervisor locked the evaluation.
        // score_confirmed_* = coordinator verified the supervisor's evaluation.
        // confirmed_at = FINAL (all parts confirmed, grade computed).
        Schema::table('evaluations', function (Blueprint $t) {
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('score_confirmed_at')->nullable();
            $t->foreignId('score_confirmed_by')->nullable()->constrained('coordinators')->nullOnDelete();
            $t->decimal('activities_grade', 5, 2)->nullable();
            $t->decimal('demo_average', 5, 2)->nullable();
        });

        DB::table('evaluations')->whereNotNull('confirmed_at')->update(['submitted_at' => DB::raw('confirmed_at')]);
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('score_confirmed_by');
            $t->dropColumn(['submitted_at', 'score_confirmed_at', 'activities_grade', 'demo_average']);
        });

        Schema::dropIfExists('demo_grade_revisions');
        Schema::dropIfExists('demo_grades');
        Schema::dropIfExists('demo_evaluator_codes');
        Schema::dropIfExists('internship_demo_schedules');
    }
};
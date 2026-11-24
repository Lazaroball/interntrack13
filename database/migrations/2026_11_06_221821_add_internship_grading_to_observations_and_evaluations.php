<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observation_schedules', function (Blueprint $table) {
            $table->enum('program', ['Field Study', 'Internship'])
                ->default('Internship')
                ->after('supervisor_id');

            $table->foreignId('deployment_id')
                ->nullable()
                ->after('supervisor_id')
                ->constrained('deployments')
                ->nullOnDelete();

            $table->string('block', 20)->nullable()->after('program');
            $table->text('note')->nullable()->after('remarks');
            $table->timestamp('completed_at')->nullable()->after('status');
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->foreignId('deployment_id')
                ->nullable()
                ->after('supervisor_id')
                ->constrained('deployments')
                ->nullOnDelete();

            $table->string('block', 20)->nullable()->after('deployment_id');
            $table->string('cooperating_school')->nullable()->after('block');
            $table->string('major')->nullable()->after('cooperating_school');

            $table->unsignedSmallInteger('other_evaluators_count')->default(0)->after('supervisor_total_score');
            $table->decimal('other_evaluators_average', 5, 2)->nullable()->after('other_evaluators_count');
            $table->decimal('final_grade', 5, 2)->nullable()->after('other_evaluators_average');
            $table->decimal('passing_grade', 5, 2)->default(75)->after('final_grade');
            $table->enum('result', ['passed', 'failed'])->nullable()->after('passing_grade');

            $table->timestamp('confirmed_at')->nullable()->after('result');
            $table->foreignId('confirmed_by')
                ->nullable()
                ->after('confirmed_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        // ── Backfill existing rows (all treated as Internship) ──
        DB::statement('
            UPDATE observation_schedules os
            JOIN students s ON s.id = os.student_id
            SET os.block = s.block
        ');

        DB::statement('
            UPDATE observation_schedules os
            SET os.deployment_id = (
                SELECT d.id FROM deployments d
                WHERE d.student_id = os.student_id
                  AND d.supervisor_id = os.supervisor_id
                ORDER BY d.id DESC
                LIMIT 1
            )
        ');

        DB::statement("
            UPDATE observation_schedules
            SET completed_at = updated_at
            WHERE status = 'completed' AND completed_at IS NULL
        ");

        DB::statement('
            UPDATE evaluations e
            JOIN observation_schedules os ON os.id = e.observation_schedule_id
            SET e.deployment_id = os.deployment_id,
                e.block = os.block
        ');

        DB::statement('
            UPDATE evaluations e
            JOIN students s ON s.id = e.student_id
            SET e.major = s.program
        ');

        DB::statement('
            UPDATE evaluations e
            JOIN deployments d ON d.id = e.deployment_id
            JOIN partner_schools ps ON ps.id = d.partner_school_id
            SET e.cooperating_school = ps.school_name
        ');
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropConstrainedForeignId('deployment_id');
            $table->dropColumn([
                'block', 'cooperating_school', 'major',
                'other_evaluators_count', 'other_evaluators_average',
                'final_grade', 'passing_grade', 'result', 'confirmed_at',
            ]);
        });

        Schema::table('observation_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deployment_id');
            $table->dropColumn(['program', 'block', 'note', 'completed_at']);
        });
    }
};
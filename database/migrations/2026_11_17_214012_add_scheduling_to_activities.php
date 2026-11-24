<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $t) {
            $t->decimal('passing_points', 6, 2)->nullable()->after('max_points');
            $t->string('submission_mode')->default('per_day')->after('passing_points');
        });

        // Which week + day an activity is open for submission (same idea as requirement_schedules).
        Schema::create('activity_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $t->unsignedSmallInteger('week_number')->nullable();   // NULL = every week
            $t->string('day_of_week');                              // monday..sunday, or "any"
            $t->timestamps();
            $t->index('activity_id');
        });

        // The files students upload for an activity.
        Schema::create('activity_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->unsignedSmallInteger('week_number');
            $t->string('day_of_week');
            $t->string('file_path')->nullable();
            $t->string('original_name')->nullable();
            $t->string('status')->default('pending');               // pending | resubmitted | approved | rejected
            $t->text('remarks')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('coordinators')->nullOnDelete();
            $t->timestamps();
            $t->unique(['activity_id', 'student_id', 'week_number', 'day_of_week'], 'activity_submission_slot_unique');
        });

        // NULL (older rows) is treated as "entered by hand", so nothing is overwritten.
        Schema::table('field_study_grades', function (Blueprint $t) {
            $t->string('grade_source')->nullable()->after('grade');   // activities | manual
        });

        // Activities that already exist: once per week, in their old week (or every week), passing = 75% of max.
        foreach (DB::table('activities')->get() as $a) {
            DB::table('activities')->where('id', $a->id)->update([
                'passing_points'  => round((float) $a->max_points * 0.75, 2),
                'submission_mode' => 'per_week',
            ]);

            DB::table('activity_schedules')->insert([
                'activity_id' => $a->id,
                'week_number' => $a->week_number,
                'day_of_week' => 'any',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('field_study_grades', function (Blueprint $t) {
            $t->dropColumn('grade_source');
        });

        Schema::dropIfExists('activity_submissions');
        Schema::dropIfExists('activity_schedules');

        Schema::table('activities', function (Blueprint $t) {
            $t->dropColumn(['passing_points', 'submission_mode']);
        });
    }
};
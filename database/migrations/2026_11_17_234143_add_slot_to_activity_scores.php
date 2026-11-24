<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('activity_scores', function (Blueprint $t) {
            $t->unsignedSmallInteger('week_number')->nullable()->after('student_id');
            $t->string('day_of_week', 10)->nullable()->after('week_number');

            // Keep the foreign keys indexed before the old unique key is dropped.
            $t->index('activity_id', 'activity_scores_activity_idx');
            $t->index('student_id', 'activity_scores_student_idx');
        });

        // The old "one score per activity + student" key. Ignore if it has another name.
        try {
            Schema::table('activity_scores', fn (Blueprint $t) => $t->dropUnique(['activity_id', 'student_id']));
        } catch (\Throwable $e) {
        }

        Schema::table('activity_scores', function (Blueprint $t) {
            $t->unique(['activity_id', 'student_id', 'week_number', 'day_of_week'], 'activity_scores_slot_unique');
        });
    }

    public function down(): void
    {
        Schema::table('activity_scores', function (Blueprint $t) {
            $t->dropUnique('activity_scores_slot_unique');
            $t->dropColumn(['week_number', 'day_of_week']);
        });
    }
};
<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirements', function (Blueprint $table) {
            // NULL for initial requirements (one file per definition).
            $table->unsignedTinyInteger('week_number')->nullable()->after('requirement_definition_id');
            $table->string('day_of_week', 10)->nullable()->after('week_number'); // monday..sunday
        });

        // Backfill existing ongoing submissions as Week 1, day taken from the submitted date.
        $ongoingIds = DB::table('requirement_definitions')
            ->where('phase', 'ongoing')
            ->pluck('id');

        DB::table('requirements')
            ->whereIn('requirement_definition_id', $ongoingIds)
            ->get(['id', 'submitted_at', 'created_at'])
            ->each(function ($row) {
                $date = Carbon::parse($row->submitted_at ?? $row->created_at);

                DB::table('requirements')->where('id', $row->id)->update([
                    'week_number' => 1,
                    'day_of_week' => strtolower($date->englishDayOfWeek),
                ]);
            });

        // One file per student + requirement + week + day.
        // Initial rows have NULL week/day, which MySQL does not treat as duplicates.
        Schema::table('requirements', function (Blueprint $table) {
            $table->unique(
                ['student_id', 'requirement_definition_id', 'week_number', 'day_of_week'],
                'requirements_unique_slot'
            );
        });
    }

    public function down(): void
    {
        Schema::table('requirements', function (Blueprint $table) {
            $table->dropUnique('requirements_unique_slot');
            $table->dropColumn(['week_number', 'day_of_week']);
        });
    }
};
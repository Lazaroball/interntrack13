<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requirement_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_definition_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('week_number')->nullable(); // NULL = every week
            $table->string('day_of_week', 10);                      // monday..sunday
            $table->timestamps();

            $table->unique(
                ['requirement_definition_id', 'week_number', 'day_of_week'],
                'requirement_schedules_unique'
            );
        });

        // Existing ongoing requirements keep working: every week, Monday to Friday.
        // The coordinator can change them from the Edit page.
        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
        $now  = now();

        $rows = [];
        foreach (DB::table('requirement_definitions')->where('phase', 'ongoing')->pluck('id') as $id) {
            foreach ($days as $day) {
                $rows[] = [
                    'requirement_definition_id' => $id,
                    'week_number'               => null,
                    'day_of_week'               => $day,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ];
            }
        }

        if ($rows) {
            DB::table('requirement_schedules')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_schedules');
    }
};
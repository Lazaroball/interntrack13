<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. requirement_definitions.gender: NULL = everyone, 'Male' or 'Female' = that sex only.
 *    Allowed values are checked in the app (RequirementDefinition::GENDERS).
 * 2. term_settings.started_at: when the admin last CHANGED the current semester.
 *    Initial and Terminal requirements lock once a student uploads after this time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            $table->string('gender', 10)->nullable()->after('is_required');
        });

        Schema::table('term_settings', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->after('semester');
        });

        // The semester that is already set started when it was last saved.
        DB::table('term_settings')->whereNull('started_at')->update([
            'started_at' => DB::raw('COALESCE(updated_at, created_at)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            $table->dropColumn('gender');
        });

        Schema::table('term_settings', function (Blueprint $table) {
            $table->dropColumn('started_at');
        });
    }
};

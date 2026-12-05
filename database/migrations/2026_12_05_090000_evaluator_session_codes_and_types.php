<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Job 2: evaluator codes made with the Final Observation schedule.
 *
 *  evaluator_access_codes
 *    session_date               the Final Observation date this code is for (one code per supervisor + school + date)
 *    code_encrypted             the code, encrypted, so the supervisor can show it again (and as a QR code)
 *    max_university_evaluators  how many University evaluators may join
 *    max_school_evaluators      how many Cooperating school evaluators may join
 *    (max_evaluators stays = the total)
 *
 *  evaluator_profiles.evaluator_type       university | school
 *  other_evaluator_results.evaluator_type  university | school (copied from the profile)
 *
 * Old codes: both limits are set to their old total, so they keep working exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluator_access_codes', function (Blueprint $t) {
            if (! Schema::hasColumn('evaluator_access_codes', 'session_date')) {
                $t->date('session_date')->nullable()->after('partner_school_id');
            }
            if (! Schema::hasColumn('evaluator_access_codes', 'code_encrypted')) {
                $t->text('code_encrypted')->nullable()->after('code_hint');
            }
            if (! Schema::hasColumn('evaluator_access_codes', 'max_university_evaluators')) {
                $t->unsignedSmallInteger('max_university_evaluators')->default(1)->after('max_evaluators');
            }
            if (! Schema::hasColumn('evaluator_access_codes', 'max_school_evaluators')) {
                $t->unsignedSmallInteger('max_school_evaluators')->default(3)->after('max_university_evaluators');
            }
        });

        // Older codes keep working as before: each kind may use the whole old limit.
        DB::table('evaluator_access_codes')->whereNull('session_date')->update([
            'max_university_evaluators' => DB::raw('max_evaluators'),
            'max_school_evaluators'     => DB::raw('max_evaluators'),
        ]);

        foreach (['evaluator_profiles' => 'evaluator_access_code_id', 'other_evaluator_results' => 'evaluator_profile_id'] as $table => $after) {
            if (! Schema::hasColumn($table, 'evaluator_type')) {
                Schema::table($table, fn (Blueprint $t) => $t->string('evaluator_type', 20)->nullable()->after($after));
            }
        }
    }

    public function down(): void
    {
        foreach (['other_evaluator_results', 'evaluator_profiles'] as $table) {
            if (Schema::hasColumn($table, 'evaluator_type')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('evaluator_type'));
            }
        }

        $columns = array_values(array_filter(
            ['session_date', 'code_encrypted', 'max_university_evaluators', 'max_school_evaluators'],
            fn ($c) => Schema::hasColumn('evaluator_access_codes', $c)
        ));

        if ($columns) {
            Schema::table('evaluator_access_codes', fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }
};

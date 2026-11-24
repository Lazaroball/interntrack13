<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluator_access_codes', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_evaluators')->default(1)->after('partner_school_id');
        });

        Schema::create('evaluator_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluator_access_code_id')->constrained('evaluator_access_codes')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('name_key', 150);
            $table->string('role', 100);
            $table->string('school', 255);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->unique(['evaluator_access_code_id', 'name_key'], 'ep_code_name_unique');
        });

        // The FK on evaluator_access_code_id currently relies on the unique index, so add a plain one first.
        Schema::table('other_evaluator_results', function (Blueprint $table) {
            $table->index('evaluator_access_code_id', 'oer_code_index');
            $table->foreignId('evaluator_profile_id')->nullable()->after('evaluator_access_code_id')
                ->constrained('evaluator_profiles')->nullOnDelete();
        });

        Schema::table('other_evaluator_results', function (Blueprint $table) {
            $table->dropUnique('oer_code_student_unique');
            $table->unique(['evaluator_profile_id', 'student_id'], 'oer_profile_student_unique');
        });

        // Existing single-evaluator codes become a profile each (limit stays 1).
        DB::table('evaluator_access_codes')->whereNotNull('evaluator_name')->orderBy('id')->each(function ($c) {
            $key = mb_strtolower(preg_replace('/\s+/', ' ', trim($c->evaluator_name)));

            $profileId = DB::table('evaluator_profiles')->insertGetId([
                'evaluator_access_code_id' => $c->id,
                'name'          => mb_substr($c->evaluator_name, 0, 150),
                'name_key'      => mb_substr($key, 0, 150),
                'role'          => $c->evaluator_role ?? '',
                'school'        => $c->evaluator_school ?? '',
                'last_login_at' => $c->last_login_at,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);

            DB::table('other_evaluator_results')
                ->where('evaluator_access_code_id', $c->id)
                ->update(['evaluator_profile_id' => $profileId]);
        });
    }

    public function down(): void
    {
        Schema::table('other_evaluator_results', function (Blueprint $table) {
            $table->dropUnique('oer_profile_student_unique');
        });

        Schema::table('other_evaluator_results', function (Blueprint $table) {
            $table->unique(['evaluator_access_code_id', 'student_id'], 'oer_code_student_unique');
            $table->dropConstrainedForeignId('evaluator_profile_id');
            $table->dropIndex('oer_code_index');
        });

        Schema::dropIfExists('evaluator_profiles');

        Schema::table('evaluator_access_codes', function (Blueprint $table) {
            $table->dropColumn('max_evaluators');
        });
    }
};
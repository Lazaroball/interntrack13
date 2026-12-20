<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Field Study evaluation form works like the Internship one: one shared form with a draft,
 * published versions (one in use), rename and "use this version". It is no longer tied to a school year.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('ct_form_versions', ['school_year', 'version'], 'unique')) {
            Schema::table('ct_form_versions', function (Blueprint $table) {
                $table->dropUnique(['school_year', 'version']);
            });
        }

        Schema::table('ct_form_versions', function (Blueprint $table) {
            $table->string('school_year', 9)->nullable()->change();
            $table->string('name', 255)->nullable()->after('id');
            $table->string('status', 20)->default('published')->after('name');
            $table->timestamp('published_at')->nullable()->after('status');
            $table->foreignId('published_by')->nullable()->after('published_at')->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('based_on_id')->nullable()->after('published_by');
        });

        // Forms that already exist become published versions, in the order they were made.
        DB::table('ct_form_versions')->orderBy('id')->get()->each(function ($v) {
            DB::table('ct_form_versions')->where('id', $v->id)->update([
                'name'         => 'Evaluation Form' . ($v->school_year ? " {$v->school_year}" : '') . " v{$v->version}",
                'status'       => 'published',
                'published_at' => $v->created_at ?? now(),
                'published_by' => $v->created_by,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('ct_form_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn(['name', 'status', 'published_at', 'based_on_id']);
        });
    }
};

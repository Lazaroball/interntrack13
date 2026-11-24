<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->timestamp('field_study_1_completed_at')->nullable()->after('field_study_completed_at');
        });

        // Anyone who already completed Field Study has also cleared FS1.
        DB::table('students')
            ->whereNotNull('field_study_completed_at')
            ->update(['field_study_1_completed_at' => DB::raw('field_study_completed_at')]);
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('field_study_1_completed_at');
        });
    }
};
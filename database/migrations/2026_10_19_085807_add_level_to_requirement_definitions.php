<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            // Field Study ongoing only: 1 = Field Study 1, 2 = Field Study 2.
            // NULL for initial requirements and for all Internship requirements.
            $table->unsignedTinyInteger('level')->nullable()->after('phase');
        });

        DB::table('requirement_definitions')
            ->where('stage', 'Field Study')
            ->where('phase', 'ongoing')
            ->update(['level' => 1]);
    }

    public function down(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            $table->dropColumn('level');
        });
    }
};
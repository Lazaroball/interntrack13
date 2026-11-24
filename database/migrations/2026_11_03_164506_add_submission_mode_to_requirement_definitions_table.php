<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            $table->string('submission_mode', 10)->default('per_day')->after('phase');
        });
    }

    public function down(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            $table->dropColumn('submission_mode');
        });
    }
};
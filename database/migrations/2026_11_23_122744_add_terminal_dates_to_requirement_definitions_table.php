<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            // Terminal requirements only. NULL for initial and ongoing.
            $table->date('start_date')->nullable()->after('semester');
            $table->date('end_date')->nullable()->after('start_date');       // the deadline
            $table->date('reopened_until')->nullable()->after('end_date');   // coordinator reopen
        });
    }

    public function down(): void
    {
        Schema::table('requirement_definitions', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'end_date', 'reopened_until']);
        });
    }
};
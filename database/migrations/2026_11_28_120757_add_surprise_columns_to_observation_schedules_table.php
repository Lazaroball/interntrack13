<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observation_schedules', function (Blueprint $table) {
            // true = surprise visit (not graded). Internship surprise visits are NOT the final observation.
            $table->boolean('is_surprise')->default(false)->after('program');
            $table->foreignId('surprise_visit_request_id')
                ->nullable()
                ->after('is_surprise')
                ->constrained('surprise_visit_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('observation_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('surprise_visit_request_id');
            $table->dropColumn('is_surprise');
        });
    }
};
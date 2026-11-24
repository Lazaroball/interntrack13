<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->json('deployment_days')->nullable()->after('deployment_date');
        });

        // Existing approved deployments get Monday to Friday.
        DB::table('deployments')
            ->whereNotNull('supervisor_id')
            ->update([
                'deployment_days' => json_encode(['monday', 'tuesday', 'wednesday', 'thursday', 'friday']),
            ]);
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->dropColumn('deployment_days');
        });
    }
};
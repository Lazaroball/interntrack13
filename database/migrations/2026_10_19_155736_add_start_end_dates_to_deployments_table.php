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
            $table->date('start_date')->nullable()->after('deployment_date');
            $table->date('end_date')->nullable()->after('start_date');
        });

        // Existing deployed students: start on the deployment date, run 15 weeks.
        DB::table('deployments')
            ->whereNotNull('deployment_date')
            ->orderBy('id')
            ->each(function ($row) {
                $start = \Carbon\Carbon::parse($row->deployment_date)->startOfDay();

                DB::table('deployments')->where('id', $row->id)->update([
                    'start_date' => $start->toDateString(),
                    'end_date'   => $start->copy()->addWeeks(15)->subDay()->toDateString(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'end_date']);
        });
    }
};
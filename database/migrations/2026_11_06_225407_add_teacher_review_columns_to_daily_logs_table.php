<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
  public function up(): void
{
    Schema::table('daily_logs', function (Blueprint $table) {
        $table->foreignId('time_in_reviewed_by_teacher')->nullable()->constrained('cooperating_teachers')->nullOnDelete();
        $table->foreignId('time_out_reviewed_by_teacher')->nullable()->constrained('cooperating_teachers')->nullOnDelete();
        $table->foreignId('paused_by_teacher')->nullable()->constrained('cooperating_teachers')->nullOnDelete();
        $table->foreignId('cancelled_by_teacher')->nullable()->constrained('cooperating_teachers')->nullOnDelete();

        // 15-day window for waiting entries
        $table->timestamp('review_expires_at')->nullable()->index();
        $table->timestamp('expired_at')->nullable();
    });
}
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('daily_logs', function (Blueprint $table) {
            //
        });
    }
};

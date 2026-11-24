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
        $table->foreignId('recorded_by_teacher')->nullable()->constrained('cooperating_teachers')->nullOnDelete();

        $table->timestamp('reminder_sent_at')->nullable();

        // Escalation to the coordinator (expired_at already exists)
        $table->string('expired_from', 30)->nullable();     // waiting_head | waiting_timeout
        $table->string('expired_decision', 10)->nullable(); // accepted | edited | rejected
        $table->foreignId('expired_decided_by')->nullable()->constrained('coordinators')->nullOnDelete();
        $table->timestamp('expired_decided_at')->nullable();
    });
}

public function down(): void
{
    Schema::table('daily_logs', function (Blueprint $table) {
        $table->dropForeign(['recorded_by_teacher']);
        $table->dropForeign(['expired_decided_by']);
        $table->dropColumn([
            'recorded_by_teacher', 'reminder_sent_at', 'expired_from',
            'expired_decision', 'expired_decided_by', 'expired_decided_at',
        ]);
    });
}
};

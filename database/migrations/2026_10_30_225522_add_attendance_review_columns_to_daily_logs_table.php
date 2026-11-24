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
    DB::statement("ALTER TABLE daily_logs MODIFY status VARCHAR(30) NOT NULL DEFAULT 'waiting_head'");

    Schema::table('daily_logs', function (Blueprint $table) {
        // What the student actually tapped (the head may later edit time_in / time_out)
        $table->time('requested_time_in')->nullable()->after('time_out');
        $table->time('requested_time_out')->nullable()->after('requested_time_in');

        // GPS at Time In (blocked outside the radius) and at Time Out (allowed, distance shown)
        $table->decimal('time_in_lat', 10, 7)->nullable();
        $table->decimal('time_in_lng', 10, 7)->nullable();
        $table->unsignedSmallInteger('time_in_accuracy_m')->nullable();
        $table->unsignedInteger('time_in_distance_m')->nullable();

        $table->decimal('time_out_lat', 10, 7)->nullable();
        $table->decimal('time_out_lng', 10, 7)->nullable();
        $table->unsignedSmallInteger('time_out_accuracy_m')->nullable();
        $table->unsignedInteger('time_out_distance_m')->nullable();

        // Student Head decisions
        $table->foreignId('time_in_reviewed_by')->nullable()->constrained('students')->nullOnDelete();
        $table->timestamp('time_in_reviewed_at')->nullable();
        $table->foreignId('time_out_reviewed_by')->nullable()->constrained('students')->nullOnDelete();
        $table->timestamp('time_out_reviewed_at')->nullable();
        $table->string('edit_reason', 255)->nullable();

        // Pause (the head closes an accepted session at this time)
        $table->timestamp('paused_at')->nullable();
        $table->foreignId('paused_by')->nullable()->constrained('students')->nullOnDelete();
        $table->string('pause_reason', 255)->nullable();

        // Cancel (only for waiting requests)
        $table->timestamp('cancelled_at')->nullable();
        $table->foreignId('cancelled_by')->nullable()->constrained('students')->nullOnDelete();
        $table->string('cancel_reason', 255)->nullable();

        // 6:00 PM Philippines time automatic close
        $table->boolean('auto_closed')->default(false);

        // "Record for student" (lost phone): live-camera photo + the head's GPS (saved, never blocks)
        $table->boolean('recorded_by_head')->default(false);
        $table->foreignId('recorded_by')->nullable()->constrained('students')->nullOnDelete();
        $table->string('photo_path')->nullable();
        $table->timestamp('photo_removed_at')->nullable();
        $table->decimal('recorded_lat', 10, 7)->nullable();
        $table->decimal('recorded_lng', 10, 7)->nullable();

        $table->index(['status', 'date']);
    });
}

public function down(): void
{
    Schema::table('daily_logs', function (Blueprint $table) {
        $table->dropConstrainedForeignId('time_in_reviewed_by');
        $table->dropConstrainedForeignId('time_out_reviewed_by');
        $table->dropConstrainedForeignId('paused_by');
        $table->dropConstrainedForeignId('cancelled_by');
        $table->dropConstrainedForeignId('recorded_by');
        $table->dropIndex(['status', 'date']);

        $table->dropColumn([
            'requested_time_in', 'requested_time_out',
            'time_in_lat', 'time_in_lng', 'time_in_accuracy_m', 'time_in_distance_m',
            'time_out_lat', 'time_out_lng', 'time_out_accuracy_m', 'time_out_distance_m',
            'time_in_reviewed_at', 'time_out_reviewed_at', 'edit_reason',
            'paused_at', 'pause_reason',
            'cancelled_at', 'cancel_reason',
            'auto_closed', 'recorded_by_head', 'photo_path', 'photo_removed_at',
            'recorded_lat', 'recorded_lng',
        ]);
    });

    DB::table('daily_logs')->whereNotIn('status', ['in_progress', 'completed'])->update(['status' => 'completed']);
    DB::statement("ALTER TABLE daily_logs MODIFY status ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress'");
}
};

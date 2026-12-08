<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->json('events')->nullable();                       // which events send a text; null = all on
            $table->unsignedTinyInteger('per_student_daily')->default(2);
            $table->unsignedSmallInteger('daily_limit')->default(45); // TextBee Free = 50 a day
            $table->unsignedInteger('monthly_limit')->default(300);   // TextBee Free = 300 a month, 0 = no limit
            $table->string('quiet_start', 5)->default('08:00');       // texts are sent only between these times
            $table->string('quiet_end', 5)->default('20:00');
            $table->unsignedTinyInteger('delay_minutes')->default(3); // wait before sending; skipped if read meanwhile
            $table->timestamps();
        });

        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('student_id')->nullable();
            $table->string('event', 60)->nullable();
            $table->string('to', 20)->nullable();
            $table->string('title')->nullable();
            $table->text('message');
            $table->string('status', 12)->default('pending');          // pending | sent | failed | skipped
            $table->string('reason')->nullable();                      // why skipped or failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('send_after')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'send_after']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('term_windows', function (Blueprint $table) {
            $table->timestamp('notified_grace_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('term_windows', function (Blueprint $table) {
            $table->dropColumn('notified_grace_at');
        });

        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('sms_settings');
    }
};

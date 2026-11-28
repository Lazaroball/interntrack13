<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surprise_visit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_school_id')->constrained('partner_schools')->cascadeOnDelete();
            $table->foreignId('supervisor_id')->constrained('supervisors')->cascadeOnDelete();
            $table->foreignId('report_id')->nullable()->constrained('head_unavailability_reports')->nullOnDelete();
            $table->unsignedBigInteger('coordinator_id')->nullable();
            $table->text('note');
            $table->string('status')->default('pending')->index(); // pending | scheduled | completed | cancelled
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surprise_visit_requests');
    }
};
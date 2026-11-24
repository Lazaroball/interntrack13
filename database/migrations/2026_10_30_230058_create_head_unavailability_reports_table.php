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
    Schema::create('head_unavailability_reports', function (Blueprint $table) {
        $table->id();
        $table->string('program');
        $table->string('block', 20);
        $table->foreignId('reported_by')->constrained('students')->cascadeOnDelete();

        // sick | lost_phone | not_attending | other
        $table->string('reason', 20);
        $table->string('note', 200)->nullable();

        // open | resolved
        $table->string('status', 10)->default('open');
        $table->foreignId('resolved_by')->nullable()->constrained('coordinators')->nullOnDelete();
        $table->foreignId('assignment_id')->nullable()
            ->constrained('student_head_assignments')->nullOnDelete();
        $table->timestamp('resolved_at')->nullable();
        $table->timestamps();

        $table->index(['program', 'block', 'status']);
        $table->index(['reported_by', 'created_at']);
    });
}

public function down(): void
{
    Schema::dropIfExists('head_unavailability_reports');
}
};

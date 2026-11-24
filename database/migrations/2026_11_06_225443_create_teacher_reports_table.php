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
    Schema::create('teacher_reports', function (Blueprint $table) {
        $table->id();
        $table->foreignId('cooperating_teacher_id')->constrained('cooperating_teachers')->cascadeOnDelete();
        $table->foreignId('partner_school_id')->constrained('partner_schools')->cascadeOnDelete();
        $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();

        // attendance | student | school | other
        $table->string('category', 12);
        $table->string('note', 500);
        $table->string('attachment_path')->nullable();

        // open | acknowledged | resolved
        $table->string('status', 14)->default('open');
        $table->foreignId('handled_by')->nullable()->constrained('coordinators')->nullOnDelete();
        $table->string('coordinator_note', 500)->nullable();
        $table->timestamp('resolved_at')->nullable();
        $table->timestamps();

        $table->index(['status', 'created_at']);
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_reports');
    }
};

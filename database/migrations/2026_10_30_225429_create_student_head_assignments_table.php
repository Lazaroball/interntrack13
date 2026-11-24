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
    Schema::create('student_head_assignments', function (Blueprint $table) {
        $table->id();
        $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
        $table->string('program');
        $table->string('block', 20);

        // permanent | temporary (a temporary head returns the role to the original on ends_at)
        $table->string('type', 12)->default('permanent');
        $table->date('ends_at')->nullable();

        // active | suspended (the original head while a temporary one serves) | ended
        $table->string('status', 12)->default('active');

        // For a temporary head: the assignment that is suspended until this one ends
        $table->foreignId('replaces_assignment_id')->nullable()
            ->constrained('student_head_assignments')->nullOnDelete();

        $table->foreignId('assigned_by')->nullable()->constrained('coordinators')->nullOnDelete();
        $table->timestamp('ended_at')->nullable();
        $table->timestamps();

        $table->index(['program', 'block', 'status']);
        $table->index(['student_id', 'status']);
    });
}

public function down(): void
{
    Schema::dropIfExists('student_head_assignments');
}
};

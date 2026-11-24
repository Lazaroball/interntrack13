<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->string('stage');                                   // Field Study | Internship
            $t->unsignedTinyInteger('level')->nullable();          // 1 or 2 (Field Study only)
            $t->string('name');
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('week_number')->nullable();   // submission week
            $t->decimal('max_points', 6, 2);
            $t->boolean('is_required')->default(true);
            $t->boolean('is_active')->default(true);
            $t->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete(); // NULL = everyone
            $t->foreignId('created_by')->nullable()->constrained('coordinators')->nullOnDelete();
            $t->timestamps();
            $t->index(['stage', 'level']);
        });

        Schema::create('activity_scores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->decimal('earned_points', 6, 2);
            $t->text('remarks')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->foreignId('checked_by')->nullable()->constrained('coordinators')->nullOnDelete();
            $t->timestamps();
            $t->unique(['activity_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_scores');
        Schema::dropIfExists('activities');
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_study_grades', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->cascadeOnDelete();

            // 1 = Field Study 1, 2 = Field Study 2
            $table->unsignedTinyInteger('level');

            $table->decimal('grade', 5, 2);
            $table->text('remarks')->nullable();

            $table->foreignId('graded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('graded_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_study_grades');
    }
};
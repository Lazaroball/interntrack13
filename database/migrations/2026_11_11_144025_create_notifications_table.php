<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->timestamp('confirmed_at')->nullable()->after('submitted_at');
            $t->foreignId('confirmed_by')->nullable()->after('confirmed_at')
                ->constrained('coordinators')->nullOnDelete();
        });

        // Append-only history: original grade, every edit, every correction.
        Schema::create('field_study_school_grade_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained('field_study_school_grades')->nullOnDelete();
            $t->string('action', 40);
            $t->decimal('old_grade', 5, 2)->nullable();
            $t->decimal('new_grade', 5, 2)->nullable();
            $t->text('old_remarks')->nullable();
            $t->text('new_remarks')->nullable();
            $t->string('old_photo_path')->nullable();
            $t->string('new_photo_path')->nullable();
            $t->text('reason')->nullable();
            $t->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('changed_by_name')->nullable();
            $t->string('changed_by_role', 40)->nullable();
            $t->timestamps();
            $t->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_study_school_grade_revisions');

        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->dropConstrainedForeignId('confirmed_by');
            $t->dropColumn('confirmed_at');
        });
    }
};
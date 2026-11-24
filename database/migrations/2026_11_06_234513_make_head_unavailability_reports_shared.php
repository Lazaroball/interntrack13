<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Loosen what only made sense for "student reports a head"
        Schema::table('head_unavailability_reports', function (Blueprint $table) {
            $table->string('program')->nullable()->change();
            $table->string('block', 20)->nullable()->change();
            $table->unsignedBigInteger('reported_by')->nullable()->change();
            $table->string('reason', 20)->nullable()->change();
            $table->string('note', 500)->nullable()->change();
            $table->string('status', 16)->default('open')->change();
        });

        Schema::table('head_unavailability_reports', function (Blueprint $table) {
            // student | head | teacher
            $table->string('reporter_type', 10)->default('student')->after('block');
            // head_unavailable | attendance | student | school | other
            $table->string('category', 20)->nullable()->after('reporter_type');
            $table->string('subject', 150)->nullable()->after('category');

            $table->foreignId('cooperating_teacher_id')->nullable()->after('reported_by')->constrained('cooperating_teachers')->nullOnDelete();
            $table->foreignId('partner_school_id')->nullable()->constrained('partner_schools')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();

            $table->string('attachment_path')->nullable();
            $table->string('attachment_type', 10)->nullable(); // image | video

            $table->string('coordinator_note', 500)->nullable();
            $table->timestamp('acknowledged_at')->nullable();
        });

        // Existing rows are all "head unavailable" reports from students
        DB::table('head_unavailability_reports')->update(['category' => 'head_unavailable']);

        // CT reports now live in this shared table
        Schema::dropIfExists('teacher_reports');
    }

    public function down(): void
    {
        // Intentionally empty: widened columns and the new shared-report columns are kept.
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supervising Teacher: a new account type, exactly one per program.
 *  - Field Study 1 and 2: grades the activities and confirms / returns the Cooperating Teacher form.
 *  - Internship: view only (the coordinator grades).
 *
 * Who graded / confirmed is stored in new columns, because the old ones point to coordinators.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM(
                'admin','coordinator','supervisor','student',
                'program_head','cooperating_teacher','supervising_teacher'
            ) NOT NULL DEFAULT 'student'");
        }

        Schema::create('supervising_teachers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('first_name', 100);
            $t->string('middle_name', 100)->nullable();
            $t->string('last_name', 100);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });

        Schema::create('supervising_teacher_programs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supervising_teacher_id')->constrained()->cascadeOnDelete();
            $t->string('program', 100)->unique(); // one Supervising Teacher per program
            $t->timestamps();
        });

        Schema::table('activity_scores', function (Blueprint $t) {
            $t->foreignId('checked_by_supervising_teacher_id')->nullable()->after('checked_by')
                ->constrained('supervising_teachers', 'id', 'act_scores_st_fk')->nullOnDelete();
        });

        Schema::table('activity_submissions', function (Blueprint $t) {
            $t->foreignId('reviewed_by_supervising_teacher_id')->nullable()->after('reviewed_by')
                ->constrained('supervising_teachers', 'id', 'act_subs_st_fk')->nullOnDelete();
        });

        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->foreignId('confirmed_by_supervising_teacher_id')->nullable()->after('confirmed_by')
                ->constrained('supervising_teachers', 'id', 'fssg_st_confirmed_fk')->nullOnDelete();
            $t->foreignId('returned_by_supervising_teacher_id')->nullable()->after('returned_by')
                ->constrained('supervising_teachers', 'id', 'fssg_st_returned_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->dropForeign('fssg_st_confirmed_fk');
            $t->dropForeign('fssg_st_returned_fk');
            $t->dropColumn(['confirmed_by_supervising_teacher_id', 'returned_by_supervising_teacher_id']);
        });
        Schema::table('activity_submissions', function (Blueprint $t) {
            $t->dropForeign('act_subs_st_fk');
            $t->dropColumn('reviewed_by_supervising_teacher_id');
        });
        Schema::table('activity_scores', function (Blueprint $t) {
            $t->dropForeign('act_scores_st_fk');
            $t->dropColumn('checked_by_supervising_teacher_id');
        });

        Schema::dropIfExists('supervising_teacher_programs');
        Schema::dropIfExists('supervising_teachers');

        if (DB::getDriverName() === 'mysql') {
            DB::table('users')->where('role', 'supervising_teacher')->update(['role' => 'coordinator', 'status' => false]);
            DB::statement("ALTER TABLE users MODIFY role ENUM(
                'admin','coordinator','supervisor','student',
                'program_head','cooperating_teacher'
            ) NOT NULL DEFAULT 'student'");
        }
    }
};

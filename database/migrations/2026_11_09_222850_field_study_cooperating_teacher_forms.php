<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_study_form_schedules', function (Blueprint $t) {
            $t->id();
            $t->string('program');
            $t->string('block', 50);
            $t->date('opens_on');
            $t->foreignId('supervisor_id')->nullable()->constrained('supervisors')->nullOnDelete();
            $t->timestamps();
            $t->unique(['program', 'block']);
        });

        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->foreignId('cooperating_teacher_id')->nullable()->after('supervisor_id')
                ->constrained('cooperating_teachers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cooperating_teacher_id');
        });

        Schema::dropIfExists('field_study_form_schedules');
    }
};
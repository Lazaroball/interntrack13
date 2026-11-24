<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $table) {
            $table->dropColumn(['ct_signed', 'principal_approved']);
            $table->string('cooperating_teacher_name')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $table) {
            $table->boolean('ct_signed')->default(false);
            $table->boolean('principal_approved')->default(false);
            $table->string('cooperating_teacher_name')->nullable(false)->change();
        });
    }
};
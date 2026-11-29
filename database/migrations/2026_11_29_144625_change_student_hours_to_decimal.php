<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->decimal('field_study_hours', 8, 4)->default(0)->change();
            $table->decimal('internship_hours', 8, 4)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->integer('field_study_hours')->default(0)->change();
            $table->integer('internship_hours')->default(0)->change();
        });
    }
};
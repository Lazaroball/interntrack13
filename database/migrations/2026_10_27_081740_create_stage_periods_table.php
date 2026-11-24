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
    Schema::create('stage_periods', function (Blueprint $table) {
        $table->id();
        $table->string('school_year', 20);
        $table->string('stage_key', 20);          // field_study_1 | field_study_2 | internship
        $table->date('start_date');
        $table->date('end_date')->nullable();     // null = start + 15 weeks
        $table->date('reopened_until')->nullable();
        $table->timestamps();

        $table->unique(['school_year', 'stage_key']);
    });
}

public function down(): void
{
    Schema::dropIfExists('stage_periods');
}
};

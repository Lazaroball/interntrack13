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
    Schema::create('cooperating_teachers', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
        $table->foreignId('partner_school_id')->constrained('partner_schools')->cascadeOnDelete();
        $table->string('first_name');
        $table->string('middle_name')->nullable();
        $table->string('last_name');
        $table->string('position')->nullable();
        $table->string('contact_number', 20)->nullable();
        $table->string('status', 10)->default('active');
        $table->foreignId('created_by')->nullable()->constrained('coordinators')->nullOnDelete();
        $table->timestamps();
    });
}
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cooperating_teachers');
    }
};

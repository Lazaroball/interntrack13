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
    Schema::table('requirement_definitions', function (Blueprint $table) {
        // null = the requirement applies to everyone
        $table->foreignId('student_id')->nullable()->after('created_by')
            ->constrained('students')->cascadeOnDelete();
    });
}

public function down(): void
{
    Schema::table('requirement_definitions', function (Blueprint $table) {
        $table->dropConstrainedForeignId('student_id');
    });
}
};

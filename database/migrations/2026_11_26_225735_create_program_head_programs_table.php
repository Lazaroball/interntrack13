<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The free-text title the admin types, e.g. "Human Kinetics". Display only.
        Schema::table('program_heads', function (Blueprint $table) {
            $table->string('program_title', 100)->nullable()->after('last_name');
        });

        // One program belongs to ONE Program Head (unique), stored UPPERCASE
        // exactly like students.program, e.g. "BSED ENGLISH".
        Schema::create('program_head_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_head_id')->constrained('program_heads')->cascadeOnDelete();
            $table->string('program', 100)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_head_programs');

        Schema::table('program_heads', function (Blueprint $table) {
            $table->dropColumn('program_title');
        });
    }
};
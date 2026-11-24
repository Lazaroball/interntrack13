<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // Allowed values (Male, Female) are enforced in the app with Rule::in(),
            // so changing them later does not need another migration.
            $table->string('gender', 10)->nullable()->after('last_name');

            // e.g. BSED, BEED, BPED
            $table->string('course_code', 20)->nullable()->after('program');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['gender', 'course_code']);
        });
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('username')->nullable()->unique()->after('name');
        });

        Schema::table('students', function (Blueprint $t) {
            $t->timestamp('profile_completed_at')->nullable()->after('registration_status');
        });

        // Existing students are already onboarded.
        DB::table('students')->update(['profile_completed_at' => now()]);

        // Let existing students also log in with their Student ID (their password is unchanged).
        DB::statement('UPDATE users u JOIN students s ON s.user_id = u.id
                       SET u.username = s.student_number
                       WHERE u.username IS NULL AND u.role = "student"');
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('username'));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('profile_completed_at'));
    }
};
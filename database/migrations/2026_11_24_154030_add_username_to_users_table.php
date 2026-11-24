<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The column may already exist, so only add what is missing.
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username')->nullable()->after('email');
            });
        }

        $hasUnique = DB::select("SHOW INDEX FROM users WHERE Column_name = 'username' AND Non_unique = 0");

        if (! $hasUnique) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('username');
            });
        }

        // Students have no email until their first login.
        // Laravel 10 or older needs: composer require doctrine/dbal
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        // A student's username is always the Student Id.
        DB::statement(
            "UPDATE users u JOIN students s ON s.user_id = u.id
             SET u.username = s.student_number
             WHERE u.role = 'student'"
        );
    }

    public function down(): void
    {
        // Left as is: the username column may have existed before this migration.
    }
};
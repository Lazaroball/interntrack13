<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
   public function up(): void
{
    Schema::table('users', function (Blueprint $table) {
        if (!Schema::hasColumn('users', 'last_login_at')) {
            $table->timestamp('last_login_at')->nullable()->after('role');
        }
        if (!Schema::hasColumn('users', 'status')) {
            $table->string('status')->default('active');
        }
    });
}

public function down(): void
{
    // Intentionally empty: columns may belong to the original users migration
}
};
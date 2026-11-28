<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_schools', function (Blueprint $table) {
            // List of divisions covered by the MOA, e.g. ["Schools Division of Pangasinan I"]
            $table->json('moa_divisions')->nullable()->after('moa_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('partner_schools', function (Blueprint $table) {
            $table->dropColumn('moa_divisions');
        });
    }
};
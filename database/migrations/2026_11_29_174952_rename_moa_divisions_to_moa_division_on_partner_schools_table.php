<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('partner_schools', 'moa_divisions')
            && ! Schema::hasColumn('partner_schools', 'moa_division')) {
            Schema::table('partner_schools', function (Blueprint $table) {
                $table->renameColumn('moa_divisions', 'moa_division');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('partner_schools', 'moa_division')
            && ! Schema::hasColumn('partner_schools', 'moa_divisions')) {
            Schema::table('partner_schools', function (Blueprint $table) {
                $table->renameColumn('moa_division', 'moa_divisions');
            });
        }
    }
};
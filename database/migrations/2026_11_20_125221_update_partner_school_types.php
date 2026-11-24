<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every existing school (soft-deleted ones too) starts as Secondary School.
        DB::table('partner_schools')->update(['school_type' => 'Secondary School']);

        DB::statement("ALTER TABLE partner_schools ALTER COLUMN school_type SET DEFAULT 'Secondary School'");

        if (Schema::hasColumn('partner_schools', 'other_school_type')) {
            Schema::table('partner_schools', function (Blueprint $t) {
                $t->dropColumn('other_school_type');
            });
        }
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE partner_schools ALTER COLUMN school_type SET DEFAULT 'School'");

        if (! Schema::hasColumn('partner_schools', 'other_school_type')) {
            Schema::table('partner_schools', function (Blueprint $t) {
                $t->string('other_school_type')->nullable()->after('school_type');
            });
        }
    }
};
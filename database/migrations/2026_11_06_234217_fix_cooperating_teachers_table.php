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
    Schema::table('cooperating_teachers', function (Blueprint $table) {
        $table->dropForeign(['created_by']);
        $table->dropColumn('created_by');
        $table->unique('partner_school_id'); // one CT per school
    });

    Schema::table('cooperating_teachers', function (Blueprint $table) {
        $table->boolean('status')->default(true)->change();
    });
}

public function down(): void
{
    Schema::table('cooperating_teachers', function (Blueprint $table) {
        $table->dropUnique(['partner_school_id']);
    });
}
};

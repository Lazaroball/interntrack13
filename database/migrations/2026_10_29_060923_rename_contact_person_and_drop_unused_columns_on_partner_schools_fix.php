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
    Schema::table('partner_schools', function (Blueprint $table) {
        $table->renameColumn('contact_person', 'principal_name');
    });

    Schema::table('partner_schools', function (Blueprint $table) {
        $table->dropColumn(['accepting_interns', 'remarks']);
    });
}

public function down(): void
{
    Schema::table('partner_schools', function (Blueprint $table) {
        $table->boolean('accepting_interns')->default(true);
        $table->text('remarks')->nullable();
    });

    Schema::table('partner_schools', function (Blueprint $table) {
        $table->renameColumn('principal_name', 'contact_person');
    });
}
};

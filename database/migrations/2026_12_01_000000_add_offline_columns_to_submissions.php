<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['requirements', 'activity_submissions'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                // When the student tapped Submit while offline (null = normal online upload).
                $t->timestamp('offline_queued_at')->nullable()->after('submitted_at');

                // Id made by the phone. A repeated upload with the same id is not saved twice.
                $t->string('client_uuid', 64)->nullable()->after('offline_queued_at')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex($table . '_client_uuid_index');
                $t->dropColumn(['offline_queued_at', 'client_uuid']);
            });
        }
    }
};

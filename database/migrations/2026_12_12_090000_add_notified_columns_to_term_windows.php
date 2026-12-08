<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The daily job sends "starts soon" and "ends in 7 days" once each; these remember that. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('term_windows', function (Blueprint $t) {
            $t->timestamp('notified_start_at')->nullable()->after('closed_at');
            $t->timestamp('notified_ending_at')->nullable()->after('notified_start_at');
        });
    }

    public function down(): void
    {
        Schema::table('term_windows', function (Blueprint $t) {
            $t->dropColumn(['notified_start_at', 'notified_ending_at']);
        });
    }
};

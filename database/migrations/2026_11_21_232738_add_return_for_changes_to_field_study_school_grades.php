<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->timestamp('returned_at')->nullable()->after('confirmed_by');
            $t->foreignId('returned_by')->nullable()->after('returned_at')
                ->constrained('coordinators')->nullOnDelete();
            $t->text('return_reason')->nullable()->after('returned_by');
        });
    }

    public function down(): void
    {
        Schema::table('field_study_school_grades', function (Blueprint $t) {
            $t->dropConstrainedForeignId('returned_by');
            $t->dropColumn(['returned_at', 'return_reason']);
        });
    }
};
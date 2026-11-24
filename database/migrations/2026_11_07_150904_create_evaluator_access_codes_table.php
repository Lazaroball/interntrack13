<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluator_access_codes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('evaluation_id')
                ->constrained('evaluations')
                ->cascadeOnDelete();

            $table->foreignId('supervisor_id')
                ->constrained('supervisors')
                ->cascadeOnDelete();

            // Optional note so the supervisor knows who the code is for.
            $table->string('label', 100)->nullable();

            // Keyed hash of the code. The plain code is never stored.
            $table->string('code_hash', 64)->unique();

            // Last 3 characters, shown so the supervisor can tell codes apart.
            $table->string('code_hint', 3);

            $table->timestamp('expires_at');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            $table->index('evaluation_id');
        });

        Schema::table('other_evaluator_results', function (Blueprint $table) {
            $table->string('evaluator_role', 100)->nullable()->after('evaluator_name');

            $table->foreignId('evaluator_access_code_id')
                ->nullable()
                ->after('evaluation_id')
                ->constrained('evaluator_access_codes')
                ->nullOnDelete();

            // Set when the photo was captured through the code flow.
            $table->timestamp('photo_captured_at')->nullable()->after('grade_image_path');
        });
    }

    public function down(): void
    {
        Schema::table('other_evaluator_results', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evaluator_access_code_id');
            $table->dropColumn(['evaluator_role', 'photo_captured_at']);
        });

        Schema::dropIfExists('evaluator_access_codes');
    }
};
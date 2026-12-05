<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grading percentages per batch (school year), set by the coordinator.
 * A school year without a row uses the newest earlier row, else config/grading.php.
 * Field Study 1 is always 100% activities.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_weights', function (Blueprint $t) {
            $t->id();
            $t->string('school_year', 9)->unique(); // e.g. 2027-2028
            $t->decimal('fs2_activities', 5, 2);
            $t->decimal('fs2_school', 5, 2);
            $t->decimal('internship_activities', 5, 2);
            $t->decimal('internship_evaluation', 5, 2);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_weights');
    }
};

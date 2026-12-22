<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The date a school's Daily Time Record opens for its Cooperating Teacher, per stage. Set by the Supervisor. */
    public function up(): void
    {
        Schema::create('dtr_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_school_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 20);                       // Field Study | Internship
            $t->date('opens_on');
            $t->foreignId('supervisor_id')->nullable()->constrained('supervisors')->nullOnDelete();
            $t->timestamps();
            $t->unique(['partner_school_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtr_schedules');
    }
};

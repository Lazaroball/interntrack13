<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Schools that already have a submitted form keep their (already open) date.
        $carry = DB::table('field_study_school_grades as g')
            ->join('deployments as d', 'd.id', '=', 'g.deployment_id')
            ->join('students as s', 's.id', '=', 'g.student_id')
            ->join('field_study_form_schedules as f', function ($j) {
                $j->on('f.program', '=', 's.program')->on('f.block', '=', 's.block');
            })
            ->whereNotNull('g.submitted_at')
            ->select('d.partner_school_id', 'f.opens_on', 'f.supervisor_id')
            ->get()
            ->groupBy('partner_school_id')
            ->map(fn ($rows) => $rows->sortBy('opens_on')->first());

        DB::table('field_study_form_schedules')->delete();

        Schema::table('field_study_form_schedules', function (Blueprint $t) {
            $t->dropUnique(['program', 'block']);
            $t->dropColumn(['program', 'block']);
        });

        Schema::table('field_study_form_schedules', function (Blueprint $t) {
            $t->foreignId('partner_school_id')->after('id')
                ->constrained('partner_schools')->cascadeOnDelete();
            $t->unique('partner_school_id');
        });

        foreach ($carry as $schoolId => $row) {
            DB::table('field_study_form_schedules')->insert([
                'partner_school_id' => $schoolId,
                'opens_on'          => $row->opens_on,
                'supervisor_id'     => $row->supervisor_id,
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('field_study_form_schedules')->delete();

        Schema::table('field_study_form_schedules', function (Blueprint $t) {
            $t->dropConstrainedForeignId('partner_school_id');
        });

        Schema::table('field_study_form_schedules', function (Blueprint $t) {
            $t->string('program')->after('id');
            $t->string('block', 50)->after('program');
            $t->unique(['program', 'block']);
        });
    }
};
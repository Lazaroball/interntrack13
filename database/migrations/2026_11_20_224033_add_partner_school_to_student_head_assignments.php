<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_head_assignments', function (Blueprint $table) {
            $table->foreignId('partner_school_id')->nullable()->after('student_id')
                ->constrained('partner_schools')->nullOnDelete();

            // removed | replaced | deployment_changed | no_school
            $table->string('end_reason', 30)->nullable()->after('ended_at');

            // Set when a head is ended automatically: the coordinator must assign again.
            $table->timestamp('flagged_at')->nullable()->after('end_reason');
            $table->timestamp('flag_cleared_at')->nullable()->after('flagged_at');

            $table->index(['partner_school_id', 'program', 'block', 'status'], 'sha_slot_status_idx');
        });

        // Reports already have partner_school_id (shared report system). Add it only if missing.
        if (! Schema::hasColumn('head_unavailability_reports', 'partner_school_id')) {
            Schema::table('head_unavailability_reports', function (Blueprint $table) {
                $table->foreignId('partner_school_id')->nullable()
                    ->constrained('partner_schools')->nullOnDelete();
            });
        }

        Schema::table('head_unavailability_reports', function (Blueprint $table) {
            $table->index(['partner_school_id', 'program', 'block', 'status'], 'hur_slot_status_idx');
        });

        /* ---------- Backfill existing data ---------- */

        $schoolOf = fn (int $studentId) => DB::table('deployments')
            ->where('student_id', $studentId)
            ->whereNull('completed_at')
            ->whereNotNull('supervisor_id')
            ->whereNotNull('deployment_date')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->value('partner_school_id');

        // Existing heads get the school they are deployed at. No school = ended and flagged.
        DB::table('student_head_assignments')
            ->whereIn('status', ['active', 'suspended'])
            ->orderBy('id')
            ->get()
            ->each(function ($row) use ($schoolOf) {
                $school = $schoolOf($row->student_id);

                if ($school) {
                    DB::table('student_head_assignments')->where('id', $row->id)
                        ->update(['partner_school_id' => $school]);
                } else {
                    DB::table('student_head_assignments')->where('id', $row->id)->update([
                        'status'     => 'ended',
                        'ended_at'   => now(),
                        'end_reason' => 'no_school',
                        'flagged_at' => now(),
                    ]);
                }
            });

        // A suspended original whose temporary head was just ended gets the role back.
        DB::table('student_head_assignments')
            ->where('status', 'suspended')->whereNotNull('partner_school_id')->get()
            ->each(function ($row) {
                $hasActive = DB::table('student_head_assignments')
                    ->where('status', 'active')
                    ->where('partner_school_id', $row->partner_school_id)
                    ->where('program', $row->program)
                    ->where('block', $row->block)
                    ->exists();

                if (! $hasActive) {
                    DB::table('student_head_assignments')->where('id', $row->id)->update(['status' => 'active']);
                }
            });

        // "Head unavailable" reports: take the school from the reporting student.
        DB::table('head_unavailability_reports')
            ->whereNull('partner_school_id')
            ->where('category', 'head_unavailable')
            ->whereNotNull('reported_by')
            ->get(['id', 'reported_by'])
            ->each(function ($r) use ($schoolOf) {
                if ($school = $schoolOf($r->reported_by)) {
                    DB::table('head_unavailability_reports')->where('id', $r->id)
                        ->update(['partner_school_id' => $school]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('head_unavailability_reports', function (Blueprint $table) {
            $table->dropIndex('hur_slot_status_idx');
        });

        Schema::table('student_head_assignments', function (Blueprint $table) {
            $table->dropIndex('sha_slot_status_idx');
            $table->dropConstrainedForeignId('partner_school_id');
            $table->dropColumn(['end_reason', 'flagged_at', 'flag_cleared_at']);
        });
    }
};
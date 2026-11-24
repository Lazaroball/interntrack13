<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class StudentHeadAssignment extends Model
{
    public const ACTIVE    = 'active';
    public const SUSPENDED = 'suspended'; // original head while a temporary one serves
    public const ENDED     = 'ended';

    public const PERMANENT = 'permanent';
    public const TEMPORARY = 'temporary';

    public const END_REMOVED            = 'removed';
    public const END_REPLACED           = 'replaced';
    public const END_DEPLOYMENT_CHANGED = 'deployment_changed';

    protected $fillable = [
        'student_id',
        'partner_school_id',
        'program',
        'block',
        'type',
        'ends_at',
        'status',
        'replaces_assignment_id',
        'assigned_by',
        'ended_at',
        'end_reason',
        'flagged_at',
        'flag_cleared_at',
    ];

    protected $casts = [
        'ends_at'         => 'date',
        'ended_at'        => 'datetime',
        'flagged_at'      => 'datetime',
        'flag_cleared_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class)->withTrashed();
    }

    public function assigner()
    {
        return $this->belongsTo(Coordinator::class, 'assigned_by');
    }

    public function replaces()
    {
        return $this->belongsTo(self::class, 'replaces_assignment_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::ACTIVE);
    }

    /** One head per partner school + program + block. */
    public function scopeForSlot($query, $schoolId, ?string $program, $block)
    {
        return $query->where('partner_school_id', $schoolId)
            ->where('program', $program)
            ->where('block', (string) $block);
    }

    /** Legacy (program + block only). Do not use for new code. */
    public function scopeForBlock($query, ?string $program, ?string $block)
    {
        return $query->where('program', $program)->where('block', (string) $block);
    }

    public function getIsTemporaryAttribute(): bool
    {
        return $this->type === self::TEMPORARY;
    }

    /**
     * Ends temporary heads whose end date has passed and gives the role back
     * to the suspended original head. The end date itself is still included.
     */
    public static function expireTemporary(): int
    {
        $today = Carbon::now('Asia/Manila')->toDateString();
        $count = 0;

        DB::transaction(function () use ($today, &$count) {
            static::where('status', self::ACTIVE)
                ->where('type', self::TEMPORARY)
                ->whereDate('ends_at', '<', $today)
                ->lockForUpdate()
                ->get()
                ->each(function (self $assignment) use (&$count) {
                    $assignment->update([
                        'status'     => self::ENDED,
                        'ended_at'   => now(),
                        'end_reason' => 'expired',
                    ]);

                    $original = $assignment->replaces;

                    if ($original
                        && $original->status === self::SUSPENDED
                        && ! static::active()->forSlot($original->partner_school_id, $original->program, $original->block)->exists()) {
                        $original->update(['status' => self::ACTIVE]);
                    }

                    $count++;
                });
        });

        return $count;
    }

    /**
     * Safety net for "the student moved". Any active/suspended head who is no longer
     * deployed (approved, not completed, not cancelled) at the assignment's school
     * is ended automatically and flagged so the coordinator assigns a new head.
     *
     * Needs no hooks in the deployment or transfer code, so bulk updates are covered.
     */
    public static function reconcile(): int
    {
        $studentIds = static::whereIn('status', [self::ACTIVE, self::SUSPENDED])
            ->whereNotNull('partner_school_id')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('deployments')
                    ->whereColumn('deployments.student_id', 'student_head_assignments.student_id')
                    ->whereColumn('deployments.partner_school_id', 'student_head_assignments.partner_school_id')
                    ->whereNull('deployments.completed_at')
                    ->whereNotNull('deployments.supervisor_id')
                    ->whereNotNull('deployments.deployment_date')
                    ->where('deployments.status', '!=', 'cancelled');
            })
            ->pluck('student_id')
            ->unique();

        foreach ($studentIds as $id) {
            static::endForStudent((int) $id, self::END_DEPLOYMENT_CHANGED);
        }

        return $studentIds->count();
    }

    /**
     * Ends every active/suspended assignment of a student. A suspended original
     * head gets the role back when a temporary head leaves. The slot is flagged
     * only when nobody is left as its head.
     */
    public static function endForStudent(int $studentId, string $reason = self::END_DEPLOYMENT_CHANGED): void
    {
        DB::transaction(function () use ($studentId, $reason) {
            $ended = collect();

            static::whereIn('status', [self::ACTIVE, self::SUSPENDED])
                ->where('student_id', $studentId)
                ->lockForUpdate()
                ->get()
                ->each(function (self $a) use ($studentId, $reason, $ended) {
                    $wasActive = $a->status === self::ACTIVE;

                    $a->update(['status' => self::ENDED, 'ended_at' => now(), 'end_reason' => $reason]);
                    $ended->push($a);

                    $original = $a->replaces;

                    if ($wasActive
                        && $original
                        && $original->status === self::SUSPENDED
                        && $original->student_id !== $studentId
                        && ! static::active()->forSlot($a->partner_school_id, $a->program, $a->block)->exists()) {
                        $original->update(['status' => self::ACTIVE]);
                    }
                });

            foreach ($ended as $a) {
                if (! static::active()->forSlot($a->partner_school_id, $a->program, $a->block)->exists()) {
                    $a->update(['flagged_at' => now(), 'flag_cleared_at' => null]);
                }
            }
        });
    }
}
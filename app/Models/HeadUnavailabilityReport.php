<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ONE shared report system.
 *
 *  - student reports "my Student Head is unavailable"  (reporter_type = student)
 *  - Student Head files a visit report                 (reporter_type = head)
 *  - Cooperating Teacher reports to the coordinator    (reporter_type = teacher)
 *
 * "Head unavailable" reports belong to a slot: partner school + program + block.
 *
 * The table name is kept so the existing code keeps working.
 */
class HeadUnavailabilityReport extends Model
{
    /** Fixed list on purpose: this is a report, not a chat. (Used by the "head unavailable" form.) */
    public const REASONS = [
        'sick'          => 'Sick',
        'lost_phone'    => 'Lost phone',
        'not_attending' => 'Not attending',
        'other'         => 'Other',
    ];

    public const NOTE_MAX         = 200; // student "head unavailable" note
    public const TEACHER_NOTE_MAX = 500; // head / teacher report message
    public const SUBJECT_MAX      = 150;

    public const REPORTER_STUDENT = 'student';
    public const REPORTER_HEAD    = 'head';
    public const REPORTER_TEACHER = 'teacher';

    public const CATEGORY_HEAD_UNAVAILABLE = 'head_unavailable';

    /** Every category. */
    public const CATEGORIES = [
        'head_unavailable' => 'Student Head unavailable',
        'attendance'       => 'Attendance concern',
        'student'          => 'Student concern',
        'school'           => 'School concern',
        'other'            => 'Other',
    ];

    /** What a head or a teacher can choose. */
    public const REPORT_CATEGORIES = [
        'attendance' => 'Attendance concern',
        'student'    => 'Student concern',
        'school'     => 'School concern',
        'other'      => 'Other',
    ];

    public const STATUS_OPEN         = 'open';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_RESOLVED     = 'resolved';

    public const STATUSES = [
        'open'         => 'Open',
        'acknowledged' => 'Acknowledged',
        'resolved'     => 'Resolved',
    ];

    protected $fillable = [
        'program',
        'block',
        'reported_by',
        'reason',
        'note',
        'status',
        'resolved_by',
        'assignment_id',
        'resolved_at',

        // shared report system
        'reporter_type',
        'category',
        'subject',
        'cooperating_teacher_id',
        'partner_school_id',
        'student_id',
        'attachment_path',
        'attachment_type',
        'coordinator_note',
        'acknowledged_at',
    ];

    protected $casts = [
        'resolved_at'     => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    /**
     * Keeps the old student form working without changing DailyLogController:
     * a report created without a type is a student's "head unavailable" report.
     */
    protected static function booted(): void
    {
        static::creating(function (self $report) {
            if (blank($report->reporter_type)) {
                $report->reporter_type = self::REPORTER_STUDENT;
            }

            if (blank($report->category) && $report->reporter_type === self::REPORTER_STUDENT) {
                $report->category = self::CATEGORY_HEAD_UNAVAILABLE;
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /** The student (or Student Head) who filed the report. */
    public function reporter()
    {
        return $this->belongsTo(Student::class, 'reported_by');
    }

    /** The Cooperating Teacher who filed the report. */
    public function teacher()
    {
        return $this->belongsTo(CooperatingTeacher::class, 'cooperating_teacher_id');
    }

    public function partnerSchool()
    {
        return $this->belongsTo(PartnerSchool::class)->withTrashed();
    }

    /** The student the report is about (optional). */
    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function resolver()
    {
        return $this->belongsTo(Coordinator::class, 'resolved_by');
    }

    public function assignment()
    {
        return $this->belongsTo(StudentHeadAssignment::class, 'assignment_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    /** Status is exactly "open". */
    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    /** Not resolved yet (open or acknowledged). */
    public function scopeUnresolved($query)
    {
        return $query->whereIn('status', [self::STATUS_OPEN, self::STATUS_ACKNOWLEDGED]);
    }

    public function scopeHeadUnavailable($query)
    {
        return $query->where('category', self::CATEGORY_HEAD_UNAVAILABLE);
    }

    public function scopeFromTeachers($query)
    {
        return $query->where('reporter_type', self::REPORTER_TEACHER);
    }

    /** One slot = partner school + program + block. */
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

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    /** Old screens read this. Falls back to the category for teacher/head reports. */
    public function getReasonLabelAttribute(): string
    {
        if (filled($this->reason)) {
            return self::REASONS[$this->reason] ?? ucfirst((string) $this->reason);
        }

        return $this->category_label;
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /** Subject like an email subject; student reports have none, so the reason is used. */
    public function getDisplayTitleAttribute(): string
    {
        return filled($this->subject) ? $this->subject : $this->reason_label;
    }

    public function getReporterLabelAttribute(): string
    {
        return match ($this->reporter_type) {
            self::REPORTER_TEACHER => 'Cooperating Teacher',
            self::REPORTER_HEAD    => 'Student Head',
            default                => 'Student',
        };
    }

    public function getReporterNameAttribute(): string
    {
        $name = match ($this->reporter_type) {
            self::REPORTER_TEACHER => $this->teacher?->full_name,
            default                => $this->reporter?->full_name,
        };

        return $name ?: 'Unknown';
    }

    public function getHasAttachmentAttribute(): bool
    {
        return filled($this->attachment_path);
    }

    public function getIsResolvedAttribute(): bool
    {
        return $this->status === self::STATUS_RESOLVED;
    }

    /** A teacher may edit or delete a report only until the coordinator reviews it. */
        /** A teacher or Student Head may edit or delete a report only until the coordinator reviews it. */
    public function getCanTeacherChangeAttribute(): bool
    {
        return in_array($this->reporter_type, [self::REPORTER_TEACHER, self::REPORTER_HEAD], true)
            && $this->status === self::STATUS_OPEN
            && $this->acknowledged_at === null
            && $this->resolved_at === null;
    }

    /*
    |--------------------------------------------------------------------------
    | Rules
    |--------------------------------------------------------------------------
    */

    /** Is a "Student Head unavailable" report still unresolved for this school + program + block? */
    public static function hasOpenForSlot($schoolId, ?string $program, $block): bool
    {
        if (blank($schoolId) || blank($program) || blank($block)) {
            return false;
        }

        return static::unresolved()
            ->headUnavailable()
            ->forSlot($schoolId, $program, $block)
            ->exists();
    }

    /**
     * Legacy check by program + block only (ignores the school).
     * Kept so old callers do not break. New code uses hasOpenForSlot().
     */
    public static function hasOpenForBlock(?string $program, ?string $block): bool
    {
        if (blank($program) || blank($block)) {
            return false;
        }

        return static::unresolved()
            ->headUnavailable()
            ->forBlock($program, $block)
            ->exists();
    }

    /**
     * Why this student cannot file a report right now. Null when allowed.
     *
     * Rules: the student needs an approved school deployment, their school + block
     * must have an active head, only one open report per school + block,
     * and one report per student per 24 hours.
     */
    public static function problemFor(Student $student): ?string
    {
        if (blank($student->program) || blank($student->block)) {
            return 'You are not assigned to a block.';
        }

        $schoolId = $student->current_school_id;

        if (! $schoolId) {
            return 'You need an approved school deployment first.';
        }

        $hasHead = StudentHeadAssignment::active()
            ->forSlot($schoolId, $student->program, $student->block)
            ->exists();

        if (! $hasHead) {
            return 'Your block at your school has no Student Head yet. Please tell your coordinator.';
        }

        if (static::hasOpenForSlot($schoolId, $student->program, $student->block)) {
            return 'A report for your block is already open. Your coordinator will assign a new Student Head.';
        }

        $recent = static::where('reported_by', $student->id)
            ->headUnavailable()
            ->where('created_at', '>=', now()->subDay())
            ->exists();

        if ($recent) {
            return 'You already filed a report in the last 24 hours.';
        }

        return null;
    }
}
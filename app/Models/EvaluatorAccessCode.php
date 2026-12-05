<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class EvaluatorAccessCode extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE  = 'active';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_EXPIRED = 'expired';

    /** Evaluator kinds. Both send a total grade and a photo of their signed paper form. */
    public const TYPE_UNIVERSITY = 'university';
    public const TYPE_SCHOOL     = 'school';

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const LENGTH   = 10;

    protected $fillable = [
        'evaluation_id', 'supervisor_id', 'label', 'code_hash', 'code_hint', 'code_encrypted',
        'program', 'block', 'partner_school_id', 'session_date', 'max_evaluators',
        'max_university_evaluators', 'max_school_evaluators',
        'evaluator_name', 'evaluator_role', 'evaluator_school',
        'expires_at', 'last_login_at', 'submitted_at', 'revoked_at',
    ];

    protected $casts = [
        'expires_at'     => 'datetime',
        'session_date'   => 'date',
        'max_university_evaluators' => 'integer',
        'max_school_evaluators'     => 'integer',
        'last_login_at'  => 'datetime',
        'submitted_at'   => 'datetime',
        'revoked_at'     => 'datetime',
        'max_evaluators' => 'integer',
    ];

    public function evaluation() { return $this->belongsTo(Evaluation::class); }
    public function supervisor() { return $this->belongsTo(Supervisor::class); }

    /** The students this code may grade. */
    public function students()
    {
        return $this->belongsToMany(Student::class, 'evaluator_access_code_students', 'evaluator_access_code_id', 'student_id')
            ->withTimestamps();
    }

    public function results()
    {
        return $this->hasMany(OtherEvaluatorResult::class, 'evaluator_access_code_id');
    }

    /** Every evaluator who joined with this code. */
    public function profiles()
    {
        return $this->hasMany(EvaluatorProfile::class, 'evaluator_access_code_id');
    }

    public static function typeLabel(?string $type): string
    {
        return $type === self::TYPE_UNIVERSITY ? 'University evaluator' : 'Cooperating school evaluator';
    }

    /** Limit for one kind of evaluator. */
    public function maxFor(string $type): int
    {
        return $type === self::TYPE_UNIVERSITY
            ? (int) $this->max_university_evaluators
            : (int) $this->max_school_evaluators;
    }

    /** Evaluators of one kind who joined. Profiles without a kind (older codes) count as cooperating school. */
    public function joinedCount(string $type): int
    {
        return $this->profiles()
            ->when($type === self::TYPE_UNIVERSITY,
                fn ($q) => $q->where('evaluator_type', self::TYPE_UNIVERSITY),
                fn ($q) => $q->where(fn ($w) => $w->where('evaluator_type', '!=', self::TYPE_UNIVERSITY)->orWhereNull('evaluator_type')))
            ->count();
    }

    /** Room for one more evaluator (of this kind, when given). */
    public function hasRoom(?string $type = null): bool
    {
        if ($this->profiles()->count() >= $this->max_evaluators) {
            return false;
        }

        return $type === null || $this->joinedCount($type) < $this->maxFor($type);
    }

    /** The plain code (XXXXX-XXXXX) for codes made with the schedule; null for older codes. */
    public function plainCode(): ?string
    {
        if (! $this->code_encrypted) {
            return null;
        }

        try {
            $plain = \Illuminate\Support\Facades\Crypt::decryptString($this->code_encrypted);
        } catch (\Throwable $e) {
            return null;
        }

        return substr($plain, 0, 5) . '-' . substr($plain, 5);
    }

    /** Set the limits; the total (max_evaluators) follows. */
    public function setLimits(int $university, int $school): void
    {
        $this->forceFill([
            'max_university_evaluators' => $university,
            'max_school_evaluators'     => $school,
            'max_evaluators'            => max(1, $university + $school),
        ])->save();
    }

    /* --------------------------------- Generation -------------------------------- */

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function hashCode(string $code): string
    {
        return hash_hmac('sha256', self::normalize($code), config('app.key'));
    }

    /**
     * One code for one program + block. The students are attached by the caller.
     *
     * @param  Collection<int, Student>  $students
     * @return array{0: self, 1: string}  [model, plain code XXXXX-XXXXX]
     */
    public static function generateFor(
        Supervisor $supervisor,
        Collection $students,
        Carbon $expiresAt,
        ?int $schoolId = null,
        int $maxEvaluators = 10,
        ?int $maxUniversity = null,
        ?int $maxSchool = null,
        ?string $sessionDate = null
    ): array {
        do {
            $plain = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $plain .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $hash = self::hashCode($plain);
        } while (self::where('code_hash', $hash)->exists());

        $first    = $students->first();
        $programs = $students->pluck('program')->unique();
        $blocks   = $students->pluck('block')->map(fn ($b) => (string) $b)->unique();

        $university = $maxUniversity ?? $maxEvaluators;
        $school     = $maxSchool ?? $maxEvaluators;
        $total      = ($maxUniversity !== null && $maxSchool !== null) ? max(1, $university + $school) : $maxEvaluators;

        $model = self::create([
            'supervisor_id'             => $supervisor->id,
            'code_hash'                 => $hash,
            'code_hint'                 => substr($plain, -3),
            'code_encrypted'            => \Illuminate\Support\Facades\Crypt::encryptString($plain),
            // A session code can mix programs / blocks; then these stay empty.
            'program'                   => $programs->count() === 1 ? $first?->program : null,
            'block'                     => $blocks->count() === 1 ? (string) ($first?->block ?? '') : null,
            'partner_school_id'         => $schoolId,
            'session_date'              => $sessionDate,
            'max_evaluators'            => $total,
            'max_university_evaluators' => $university,
            'max_school_evaluators'     => $school,
            'expires_at'                => $expiresAt,
        ]);

        $model->students()->attach($students->pluck('id')->all());

        return [$model, substr($plain, 0, 5) . '-' . substr($plain, 5)];
    }

    /**
     * The code of a Final Observation session (supervisor + school + date).
     * Creates it when missing, then adds the students. Returns [code, plain code if new].
     *
     * @param  Collection<int, Student>  $students
     * @return array{0: self, 1: ?string}
     */
    public static function forSession(Supervisor $supervisor, int $schoolId, string $date, Collection $students, int $maxUniversity, int $maxSchool): array
    {
        $code = self::where('supervisor_id', $supervisor->id)
            ->where('partner_school_id', $schoolId)
            ->whereDate('session_date', $date)
            ->usable()
            ->lockForUpdate()
            ->latest('id')
            ->first();

        if ($code) {
            $code->students()->syncWithoutDetaching($students->pluck('id')->all());

            return [$code, null];
        }

        // Open on the date, usable until the end of the next day (Philippines time).
        $expires = Carbon::parse($date . ' 23:59:59', 'Asia/Manila')->addDay();

        return self::generateFor($supervisor, $students, $expires, $schoolId, $maxUniversity + $maxSchool, $maxUniversity, $maxSchool, $date);
    }

    /** Remove a student from this supervisor's session codes (reschedule / cancel). Empty codes are revoked. */
    public static function removeFromSessions(int $supervisorId, int $studentId): void
    {
        $codes = self::where('supervisor_id', $supervisorId)
            ->whereNotNull('session_date')
            ->whereNull('revoked_at')
            ->whereHas('students', fn ($q) => $q->where('students.id', $studentId))
            ->get();

        foreach ($codes as $code) {
            $code->students()->detach($studentId);

            if (! $code->students()->exists()) {
                $code->forceFill(['revoked_at' => now()])->save();
            }
        }
    }

    public static function findByPlain(string $code): ?self
    {
        $normalized = self::normalize($code);

        return strlen($normalized) === self::LENGTH
            ? self::where('code_hash', self::hashCode($normalized))->first()
            : null;
    }

    /* ----------------------------------- State ----------------------------------- */

    public function isRevoked(): bool { return $this->revoked_at !== null; }
    public function isExpired(): bool { return $this->expires_at->isPast(); }

    /** Not revoked and not expired. The demo date is checked per student. */
    public function isUsable(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    public function getStatusAttribute(): string
    {
        return match (true) {
            $this->isRevoked() => self::STATUS_REVOKED,
            $this->isExpired() => self::STATUS_EXPIRED,
            default            => self::STATUS_ACTIVE,
        };
    }

    public function scopeUsable($query)
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** Students whose final observation date has arrived (Philippines time). */
    public function openStudents(): Collection
    {
        $today = now('Asia/Manila')->toDateString();
        $ids   = $this->students()->pluck('students.id');

        $open = ObservationSchedule::internship()->notCancelled()
            ->whereIn('student_id', $ids)
            ->whereDate('observation_date', '<=', $today)
            ->pluck('student_id')->unique();

        return $this->students()->whereIn('students.id', $open)->whereNull('students.archived_at')->get();
    }

    /** The earliest demo date of this code's students. */
    public function nextOpenDate(): ?Carbon
    {
        $date = ObservationSchedule::internship()->notCancelled()
            ->whereIn('student_id', $this->students()->pluck('students.id'))
            ->min('observation_date');

        return $date ? Carbon::parse($date) : null;
    }
}
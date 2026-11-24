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

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const LENGTH   = 10;

    protected $fillable = [
        'evaluation_id', 'supervisor_id', 'label', 'code_hash', 'code_hint',
        'program', 'block', 'partner_school_id', 'max_evaluators',
        'evaluator_name', 'evaluator_role', 'evaluator_school',
        'expires_at', 'last_login_at', 'submitted_at', 'revoked_at',
    ];

    protected $casts = [
        'expires_at'     => 'datetime',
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

    public function hasRoom(): bool
    {
        return $this->profiles()->count() < $this->max_evaluators;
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
    public static function generateFor(Supervisor $supervisor, Collection $students, Carbon $expiresAt, ?int $schoolId = null, int $maxEvaluators = 10): array
    {
        do {
            $plain = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $plain .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $hash = self::hashCode($plain);
        } while (self::where('code_hash', $hash)->exists());

        $first = $students->first();

        $model = self::create([
            'supervisor_id'     => $supervisor->id,
            'code_hash'         => $hash,
            'code_hint'         => substr($plain, -3),
            'program'           => $first?->program,
            'block'             => (string) ($first?->block ?? ''),
            'partner_school_id' => $schoolId,
            'max_evaluators'    => $maxEvaluators,
            'expires_at'        => $expiresAt,
        ]);

        $model->students()->attach($students->pluck('id')->all());

        return [$model, substr($plain, 0, 5) . '-' . substr($plain, 5)];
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
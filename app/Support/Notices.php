<?php

namespace App\Support;

use App\Models\CooperatingTeacher;
use App\Models\ProgramHead;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\SupervisingTeacher;
use App\Models\User;
use App\Notifications\StaffNotice;
use App\Notifications\StudentNotice;

/**
 * One place to send the notices of config/role_notices.php to the right people.
 * Every method never throws and sends nothing when the text key was removed from the config.
 */
class Notices
{
    /** [title, message] with the {placeholders} filled in, or null when the key is not in the config. */
    public static function text(string $key, array $vars = []): ?array
    {
        $text = (config('role_notices') ?? [])[$key] ?? null;

        if (! is_array($text)) {
            return null;
        }

        $replace = [];
        foreach ($vars as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        return [strtr($text[0], $replace), strtr($text[1], $replace)];
    }

    /** $sms = false keeps this student's notice in the app only (no text), even for an event that sends texts. */
    public static function student(?Student $student, string $key, array $vars = [], ?string $url = null, bool $sms = true): void
    {
        if ($student && $text = self::text($key, $vars)) {
            StudentNotice::send($student, $text[0], $text[1], $url, $sms ? $key : null);
        }
    }

    public static function students(iterable $students, string $key, array $vars = [], ?string $url = null, bool $sms = true): void
    {
        foreach ($students as $student) {
            self::student($student, $key, $vars, $url, $sms);
        }
    }

    /** Active users only, each once. */
    public static function users($users, string $key, array $vars = [], ?string $url = null): void
    {
        $users = collect($users)->filter(fn ($u) => $u instanceof User && $u->status)->unique('id');

        if ($users->isNotEmpty() && $text = self::text($key, $vars)) {
            StaffNotice::toUsers($users, $text[0], $text[1], $url);
        }
    }

    public static function coordinators(string $key, array $vars = [], ?string $url = null): void
    {
        self::users(User::where('role', 'coordinator')->where('status', true)->get(), $key, $vars, $url);
    }

    /** The Program Heads that handle this program (or every Program Head when $program is null). */
    public static function programHeads(?string $program, string $key, array $vars = [], ?string $url = null): void
    {
        $heads = ProgramHead::with('user')
            ->when($program !== null, fn ($q) => $q->whereHas('programs', fn ($p) => $p->where('program', $program)))
            ->get();

        self::users($heads->map->user, $key, $vars, $url);
    }

    public static function programHead(?ProgramHead $head, string $key, array $vars = [], ?string $url = null): void
    {
        self::users([$head?->user], $key, $vars, $url);
    }

    public static function supervisingTeachers(?string $program, string $key, array $vars = [], ?string $url = null): void
    {
        $teachers = SupervisingTeacher::with('user')
            ->when($program !== null, fn ($q) => $q->whereHas('programs', fn ($p) => $p->where('program', $program)))
            ->get();

        self::users($teachers->map->user, $key, $vars, $url);
    }

    public static function supervisingTeacher(?SupervisingTeacher $teacher, string $key, array $vars = [], ?string $url = null): void
    {
        self::users([$teacher?->user], $key, $vars, $url);
    }

    public static function supervisors(string $key, array $vars = [], ?string $url = null): void
    {
        self::users(Supervisor::with('user')->get()->map->user, $key, $vars, $url);
    }

    public static function cooperatingTeachers(string $key, array $vars = [], ?string $url = null): void
    {
        self::users(CooperatingTeacher::with('user')->get()->map->user, $key, $vars, $url);
    }
}

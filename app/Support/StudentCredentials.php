<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * ONE place that decides how Student Ids, names and default passwords are cleaned.
 * The import and the login both use it, so what is stored and what is typed always match.
 */
class StudentCredentials
{
    /** Trim, turn non-breaking spaces into spaces, collapse repeated whitespace. */
    public static function clean(mixed $value): string
    {
        $v = str_replace("\xC2\xA0", ' ', (string) $value);
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;

        return trim($v);
    }

    /** " 2023 - 1168 " -> "2023-1168" (no spaces, uppercase). */
    public static function studentId(mixed $value): string
    {
        return strtoupper(str_replace(' ', '', self::clean($value)));
    }

    /** Letters and digits only, uppercase, accents removed. "De la Peña, Jr." -> "DELAPENAJR" */
    public static function alnum(string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($value))) ?? '';
    }

    /** Last 4 DIGITS of the Student Id. "2021-00123" -> "0123" */
    public static function lastFour(string $studentId): ?string
    {
        $digits = preg_replace('/\D+/', '', $studentId) ?? '';

        return strlen($digits) >= 4 ? substr($digits, -4) : null;
    }

    /** DE LA CRUZ + 2021-00123 -> DELACRUZ0123. Null when it cannot be built. */
    public static function defaultPassword(string $lastName, string $studentId): ?string
    {
        $name = self::alnum($lastName);
        $four = self::lastFour($studentId);

        return ($name === '' || $four === null) ? null : $name . $four;
    }
}
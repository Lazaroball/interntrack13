<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use App\Notifications\VerifyStudentEmail;
use App\Services\LateEnrolleeAccountService;

/**
 * A student's email only counts when the student clicked the link we sent to it.
 * Imported accounts start with a made-up address (@students.interntrack.local) that can never be verified.
 */
class StudentEmail
{
    public static function verified(?User $user): bool
    {
        return $user !== null
            && $user->email_verified_at !== null
            && ! LateEnrolleeAccountService::isPlaceholderEmail($user->email);
    }

    /** A real address the student typed (not empty, not the made-up one). */
    public static function real(?string $email): bool
    {
        return filled($email) && ! LateEnrolleeAccountService::isPlaceholderEmail($email);
    }

    /** Saves a new address on the account and the student record. It is unverified until the link is clicked. */
    public static function change(User $user, string $email): void
    {
        $email = strtolower(trim($email));

        if ($user->email !== $email) {
            $user->forceFill(['email' => $email, 'email_verified_at' => null])->save();
        }

        Student::where('user_id', $user->id)->update(['email' => $email]);
    }

    /** Sends the verification link. Returns null on success, or a short message for the student when it failed. */
    public static function sendLink(User $user): ?string
    {
        try {
            $user->notify(new VerifyStudentEmail());

            return null;
        } catch (\Throwable $e) {
            report($e);

            return 'We could not send the email right now. Check the address and try again in a few minutes.';
        }
    }
}

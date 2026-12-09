<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Support\StudentEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StudentProfileSetupController extends Controller
{
    /** Change this text version whenever the terms change. */
    public const TERMS_VERSION = '2026-11-v1';

    public function edit()
    {
        $student = Student::where('user_id', auth()->id())->firstOrFail();

        if ($student->profile_completed_at !== null) {
            return redirect()->route('student.dashboard');
        }

        $user = auth()->user();

        return view('student.profile-complete', [
            'student'       => $student,
            'email'         => $this->isPlaceholderEmail($user->email) ? '' : (string) $user->email,
            'needsPassword' => (bool) $user->must_change_password,
        ]);
    }

    public function update(Request $request)
    {
        $user    = $request->user();
        $student = Student::where('user_id', $user->id)->firstOrFail();

        $needsPassword = (bool) $user->must_change_password;

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $rules = [
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
                function ($attribute, $value, $fail) {
                    if ($this->isPlaceholderEmail($value)) {
                        $fail('Please enter your real email address. It is used to reset your password.');
                    }
                },
            ],
            'terms' => ['accepted'],
        ];

        if ($needsPassword) {
            $rules['password'] = [
                'required', 'confirmed', Password::defaults(),
                function ($attribute, $value, $fail) use ($user) {
                    if (Hash::check($value, $user->password)) {
                        $fail('Please choose a password different from your default one.');
                    }
                },
            ];
        }

        $data = $request->validate($rules, [
            'terms.accepted' => 'You must agree to the Terms and Data Privacy Consent to continue.',
        ]);

        DB::transaction(function () use ($user, $student, $data, $needsPassword) {
            // Unverified until the student clicks the link we email below.
            $userUpdate = ['email' => $data['email']];

            if ($needsPassword) {
                $userUpdate['password']             = $data['password']; // hashed by the cast
                $userUpdate['must_change_password'] = false;
            }

            $emailChanged = $user->email !== $data['email'];

            $user->update($userUpdate);

            if ($emailChanged) {
                $user->forceFill(['email_verified_at' => null])->save();
            }

            $student->forceFill([
                'email'                => $data['email'],
                'terms_accepted_at'    => now(),
                'terms_version'        => self::TERMS_VERSION,
                'profile_completed_at' => now(),
            ])->save();
        });

        if (! StudentEmail::verified($user->fresh())) {
            $error = StudentEmail::sendLink($user->fresh());

            return redirect()->route('student.email.show')->with(
                $error ? 'error' : 'success',
                $error ?: "Profile saved. We sent a verification link to {$data['email']}. Open it to start using InternTrack."
            );
        }

        return redirect()->route('student.dashboard')->with('success', 'Profile saved. Welcome to InternTrack!');
    }

    /** Empty email counts as "not set". Uses the late-enrollee check when that class has it. */
    private function isPlaceholderEmail(?string $email): bool
    {
        if ($email === null || trim($email) === '') {
            return true;
        }

        $service = \App\Services\LateEnrolleeAccountService::class;

        return class_exists($service) && method_exists($service, 'isPlaceholderEmail')
            ? (bool) $service::isPlaceholderEmail($email)
            : false;
    }
}
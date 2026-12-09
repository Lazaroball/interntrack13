<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Support\StudentEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StudentProfileController extends Controller
{
    /**
     * Display the authenticated student's profile.
     *
     * GET /student/profile
     * Route name: student.profile
     */
    public function index(): View
    {
        $student = Student::where('user_id', Auth::id())->first();

        abort_unless($student !== null, 403, 'No student profile found for this account.');

        return view('student.profile', [
            'student' => $student,
        ]);
    }

    /** GET /student/profile/settings (email, mobile number, photo) */
    public function settings(): View
    {
        $student = Student::where('user_id', Auth::id())->first();

        abort_unless($student !== null, 403, 'No student profile found for this account.');

        return view('student.profile-settings', [
            'student' => $student,
            'user'    => Auth::user(),
        ]);
    }

    /** PUT /student/profile/settings */
    public function updateSettings(Request $request)
    {
        $user    = $request->user();
        $student = Student::where('user_id', $user->id)->firstOrFail();

        $request->merge([
            'email'         => strtolower(trim((string) $request->input('email'))),
            'mobile_number' => $this->normalizeMobile((string) $request->input('mobile_number')),
        ]);

        $data = $request->validate([
            'email'         => [
                'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id),
                function ($attribute, $value, $fail) {
                    if (! StudentEmail::real($value)) {
                        $fail('Please enter your real email address.');
                    }
                },
            ],
            'mobile_number' => ['required', 'regex:/^09\d{9}$/'],
            'photo'         => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ], [
            'mobile_number.regex' => 'Enter a valid mobile number, for example 09123456789.',
        ]);

        $newPhoto = $request->hasFile('photo')
            ? $request->file('photo')->store('profile-photos', 'public')
            : null;

        $oldPhoto = $user->profile_photo;

        $emailChanged = $user->email !== $data['email'];

        DB::transaction(function () use ($user, $student, $data, $newPhoto, $emailChanged) {
            $userUpdate = [
                'email'         => $data['email'],
                'mobile_number' => $data['mobile_number'],
            ];


            if ($newPhoto) {
                $userUpdate['profile_photo'] = $newPhoto;
            }

            $user->update($userUpdate);

            // A new address must be verified again (email_verified_at is not mass assignable).
            if ($emailChanged) {
                $user->forceFill(['email_verified_at' => null])->save();
            }

            $student->forceFill([
                'email'         => $data['email'],
                'mobile_number' => $data['mobile_number'],
            ])->save();
        });

        // Remove the old file only after the database saved.
        if ($newPhoto && $oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        if ($emailChanged) {
            $error = StudentEmail::sendLink($user->fresh());

            return redirect()->route('student.email.show')->with(
                $error ? 'error' : 'success',
                $error ?: "Saved. We sent a verification link to {$data['email']}. Open it to keep using InternTrack."
            );
        }

        return redirect()->route('student.profile.settings')->with('success', 'Your profile settings were saved.');
    }

    /** 9123456789 / +639123456789 -> 09123456789 */
    private function normalizeMobile(string $mobile): string
    {
        $digits = preg_replace('/\D+/', '', $mobile) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '63')) {
            return '0' . substr($digits, 2);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            return '0' . $digits;
        }

        return $digits;
    }
}
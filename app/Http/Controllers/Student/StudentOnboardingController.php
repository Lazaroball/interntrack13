<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\LateEnrolleeAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StudentOnboardingController extends Controller
{
    public function show(Request $request)
    {
        $user    = $request->user();
        $student = $user->student;
        abort_unless($student, 403, 'No student profile found for this account.');

        if ($student->profile_completed_at !== null) {
            return redirect()->route('student.dashboard');
        }

        return view('student.onboarding', [
            'user'          => $user,
            'student'       => $student,
            'needsPassword' => (bool) $user->must_change_password,
            'needsGender'   => blank($student->gender),
            'needsBlock'    => blank($student->block),
            'emailValue'    => LateEnrolleeAccountService::isPlaceholderEmail($user->email) ? '' : $user->email,
        ]);
    }

    public function store(Request $request)
    {
        $user    = $request->user();
        $student = $user->student;
        abort_unless($student, 403);

        $needsPassword = (bool) $user->must_change_password;
        $needsGender   = blank($student->gender);
        $needsBlock    = blank($student->block);

        $rules = [
            'photo'         => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'email'         => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile_number' => ['required', 'string', 'regex:/^[0-9+\-\s]{7,20}$/'],
        ];

        if ($needsGender) {
            $rules['gender'] = ['required', 'in:Male,Female'];
        }
        if ($needsBlock) {
            $rules['block'] = ['required', 'in:' . implode(',', range(1, 10))];
        }
        if ($needsPassword) {
            $rules['password'] = ['required', 'confirmed', Password::defaults(),
                function ($attr, $value, $fail) use ($user) {
                    if (Hash::check($value, $user->password)) {
                        $fail('Please choose a password different from your default one.');
                    }
                }];
        }

        $data = $request->validate($rules);
        $path = $request->file('photo')->store('profile-photos', 'public');

        DB::transaction(function () use ($user, $student, $data, $path, $needsPassword, $needsGender, $needsBlock) {
            if ($user->profile_photo) {
                Storage::disk('public')->delete($user->profile_photo);
            }

            $userUpdate = [
                'email'         => $data['email'],
                'mobile_number' => $data['mobile_number'],
                'profile_photo' => $path,
            ];
            if ($needsPassword) {
                $userUpdate['password']             = $data['password']; // hashed by cast
                $userUpdate['must_change_password'] = false;
            }
            $user->update($userUpdate);

            $studentUpdate = [
                'email'                => $data['email'],
                'mobile_number'        => $data['mobile_number'],
                'profile_completed_at' => now(),
            ];
            if ($needsGender) $studentUpdate['gender'] = $data['gender'];
            if ($needsBlock)  $studentUpdate['block']  = $data['block'];
            $student->update($studentUpdate);
        });

        return redirect()->route('student.dashboard')->with('success', 'Welcome! Your profile is complete.');
    }
}
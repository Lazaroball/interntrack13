<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\StudentEmail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailVerificationController extends Controller
{
    /** The page a student sees until the email is verified. */
    public function show(Request $request)
    {
        $user = $request->user();

        if (StudentEmail::verified($user)) {
            return redirect()->route('student.dashboard');
        }

        return view('student.verify-email', [
            'email' => StudentEmail::real($user->email) ? $user->email : '',
        ]);
    }

    /** Saves the address (if it was changed) and sends a fresh link. */
    public function send(Request $request)
    {
        $user = $request->user();

        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
                function ($attribute, $value, $fail) {
                    if (! StudentEmail::real($value)) {
                        $fail('Please enter your real email address.');
                    }
                },
            ],
        ]);

        StudentEmail::change($user, $data['email']);

        if ($error = StudentEmail::sendLink($user->fresh())) {
            return back()->withInput()->withErrors(['email' => $error]);
        }

        return back()->with('success', "We sent a link to {$data['email']}. Open it to finish. Check your spam folder too.");
    }

    /** The link in the email. It is signed, so it works even when the student is not logged in on that device. */
    public function verify(Request $request, int $id, string $hash)
    {
        $user = User::where('role', 'student')->find($id);

        abort_unless($user && StudentEmail::real($user->email) && hash_equals(sha1($user->email), $hash), 403);

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return auth()->check()
            ? redirect()->route('student.dashboard')->with('success', 'Your email is verified.')
            : redirect()->route('login')->with('status', 'Your email is verified. You can log in now.');
    }
}

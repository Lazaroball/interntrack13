<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // A student's email must be verified first. Made-up addresses (@students.interntrack.local) can never receive mail.
        $user = \App\Models\User::where('email', strtolower(trim((string) $request->input('email'))))->first();

        if ($user && $user->role === 'student' && ! \App\Support\StudentEmail::verified($user)) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'This email is not verified yet, so we cannot send a reset link to it. Log in with your Student ID and your current password to verify it, or ask your Program Head to reset your password.',
            ]);
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $status = Password::sendResetLink(
            $request->only('email')
        );

        return $status == Password::RESET_LINK_SENT
                    ? back()->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}

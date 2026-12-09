<?php

namespace App\Http\Middleware;

use App\Models\Student;
use App\Support\StudentEmail;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A student whose email is not verified can only see the "Verify your email" page.
 * Runs after the profile check: a student who has not completed the profile is sent there first.
 */
class EnsureStudentEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role === 'student'
            && ! $request->routeIs('student.email.*', 'student.profile.complete', 'student.profile.complete.store', 'logout')) {

            $student = Student::where('user_id', $user->id)->first();

            if ($student && $student->profile_completed_at !== null && ! StudentEmail::verified($user)) {
                abort_if($request->expectsJson(), 403, 'Verify your email first.');

                return redirect()->route('student.email.show');
            }
        }

        return $next($request);
    }
}

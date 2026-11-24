<?php

namespace App\Http\Middleware;

use App\Models\Student;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A student whose profile is not completed (email, mobile number, block)
 * is sent to the "Complete your profile" page until it is saved.
 * Runs again for Year 4 students, because the Internship move clears profile_completed_at.
 */
class EnsureStudentProfileComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role === 'student' && ! $request->routeIs('student.profile.complete', 'student.profile.complete.store', 'logout')) {
            $student = Student::where('user_id', $user->id)->first();

            if ($student && $student->profile_completed_at === null) {
                return redirect()->route('student.profile.complete');
            }
        }

        return $next($request);
    }
}
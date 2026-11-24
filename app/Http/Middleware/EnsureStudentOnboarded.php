<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudentOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role === 'student') {
            $student = $user->student;

            if ($student && $student->profile_completed_at === null) {
                return redirect()->route('student.onboarding');
            }
        }

        return $next($request);
    }
}
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only an ACTIVE Cooperating Teacher account gets through.
 * Checked on every request, so deactivating the account works immediately.
 */
class EnsureCooperatingTeacher
{
    public function handle(Request $request, Closure $next): Response
    {
        $user    = $request->user();
        $teacher = $user?->cooperatingTeacher;

        abort_unless(
            $user
                && $user->role === 'cooperating_teacher'
                && $user->status
                && $teacher
                && $teacher->status,
            403,
            'Only an active Cooperating Teacher can use this page.'
        );

        $request->attributes->set('teacher', $teacher->loadMissing('partnerSchool'));

        return $next($request);
    }
}
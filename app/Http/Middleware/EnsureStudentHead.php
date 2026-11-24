<?php

namespace App\Http\Middleware;

use App\Models\StudentHeadAssignment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a student who is the ACTIVE Student Head of a block gets through.
 * Checked on every request, so removing the role works immediately.
 */
class EnsureStudentHead
{
    
    public function handle(Request $request, Closure $next): Response
    {
        StudentHeadAssignment::reconcile();       // a head who moved school loses access immediately
StudentHeadAssignment::expireTemporary();
        // An expired temporary head loses access right away.
        StudentHeadAssignment::expireTemporary();

        $student = $request->user()?->student;

        $assignment = $student
            ? StudentHeadAssignment::active()->where('student_id', $student->id)->first()
            : null;

        abort_unless($assignment, 403, 'Only the Student Head of a block can use this page.');

        $request->attributes->set('head', $student);
        $request->attributes->set('head_assignment', $assignment);

        return $next($request);
    }
}
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        $middleware->alias([
            'role'                => \App\Http\Middleware\RoleMiddleware::class,
            'student.head'        => \App\Http\Middleware\EnsureStudentHead::class,
            'evaluator.session'   => \App\Http\Middleware\EnsureEvaluatorSession::class,
            'cooperating.teacher' => \App\Http\Middleware\EnsureCooperatingTeacher::class,
            'student.profile'     => \App\Http\Middleware\EnsureStudentProfileComplete::class,
            'student.email'       => \App\Http\Middleware\EnsureStudentEmailVerified::class,
        ]);

        // Signs out students whose record was archived, even mid-session.
       $middleware->web(append: [
    \App\Http\Middleware\EnsureStudentNotArchived::class,
    // Makes every page installable as a phone app.      // add
    \App\Http\Middleware\InjectPwaTags::class,           // add
]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
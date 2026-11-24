<?php

namespace App\Http\Middleware;

use App\Models\EvaluatorAccessCode;
use App\Models\EvaluatorProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEvaluatorSession
{
    public const SESSION_KEY = 'evaluator_access_code_id';
    public const PROFILE_KEY = 'evaluator_profile_id';

    public function handle(Request $request, Closure $next): Response
    {
        $id        = $request->session()->get(self::SESSION_KEY);
        $profileId = $request->session()->get(self::PROFILE_KEY);

        $code = $id ? EvaluatorAccessCode::find($id) : null;

        if (! $code || ! $code->isUsable()) {
            $request->session()->forget([self::SESSION_KEY, self::PROFILE_KEY]);

            return redirect()
                ->route('evaluator.login')
                ->withErrors(['code' => 'Your session has ended or this code is no longer valid. Please use a valid code.']);
        }

        $profile = $profileId
            ? EvaluatorProfile::where('evaluator_access_code_id', $code->id)->find($profileId)
            : null;

        // The code is valid but the details are not filled in yet: send them to the details page.
        if (! $profile && ! $request->routeIs('evaluator.profile', 'evaluator.profile.save', 'evaluator.logout')) {
            return redirect()->route('evaluator.profile');
        }

        $request->attributes->set('evaluatorCode', $code);
        $request->attributes->set('evaluatorProfile', $profile);

        return $next($request);
    }
}
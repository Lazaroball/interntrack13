<?php

namespace App\Http\Controllers\Evaluator;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureEvaluatorSession;
use App\Models\EvaluatorAccessCode;
use App\Models\EvaluatorProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EvaluatorAuthController extends Controller
{
    /** ?code=XXXXX-XXXXX (from the QR code) fills the code in. */
    public function showLogin(Request $request)
    {
        if ($request->session()->has(EnsureEvaluatorSession::SESSION_KEY)
            && $request->session()->has(EnsureEvaluatorSession::PROFILE_KEY)) {
            return redirect()->route('evaluator.form');
        }

        return view('evaluator.login');
    }

    /** Step 1: the code only. */
    public function login(Request $request)
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:32']]);

        $invalid = fn (string $message = 'This code is invalid or expired.') => back()
            ->withInput([])
            ->withErrors(['code' => $message]);

        $code = EvaluatorAccessCode::findByPlain($validated['code']);

        if (! $code || ! $code->isUsable()) {
            return $invalid();
        }

        if ($code->openStudents()->isEmpty()) {
            $date = $code->nextOpenDate();

            return $invalid($date
                ? 'The demo opens on ' . $date->format('F j, Y') . '. Please come back on that date.'
                : 'No final observation is scheduled for this code yet.');
        }

        $request->session()->regenerate();
        $request->session()->put(EnsureEvaluatorSession::SESSION_KEY, $code->id);
        $request->session()->forget(EnsureEvaluatorSession::PROFILE_KEY);

        return redirect()->route('evaluator.profile');
    }

    /** Step 2: the evaluator's details. */
    public function showProfile(Request $request)
    {
        return view('evaluator.profile', [
            'code'    => $request->attributes->get('evaluatorCode'),
            'profile' => $request->attributes->get('evaluatorProfile'),
        ]);
    }

    public function saveProfile(Request $request)
    {
        $validated = $request->validate([
            'evaluator_type'   => ['required', 'in:' . EvaluatorAccessCode::TYPE_UNIVERSITY . ',' . EvaluatorAccessCode::TYPE_SCHOOL],
            'evaluator_name'   => ['required', 'string', 'max:150'],
            'evaluator_role'   => ['required', 'string', 'max:100'],
            'evaluator_school' => ['required', 'string', 'max:255'],
        ]);

        $code = $request->attributes->get('evaluatorCode');
        $name = trim(preg_replace('/\s+/', ' ', $validated['evaluator_name']));
        $key  = EvaluatorProfile::keyFor($name);

        $type = $validated['evaluator_type'];

        $profile = DB::transaction(function () use ($code, $name, $key, $validated, $type) {
            // Lock the code row so two people cannot take the last slot at the same time.
            $locked = EvaluatorAccessCode::whereKey($code->id)->lockForUpdate()->firstOrFail();

            $profile = EvaluatorProfile::where('evaluator_access_code_id', $locked->id)
                ->where('name_key', $key)->first();

            if (! $profile) {
                if (! $locked->hasRoom($type)) {
                    return null;
                }

                $profile = new EvaluatorProfile([
                    'evaluator_access_code_id' => $locked->id,
                    'name_key'                 => $key,
                ]);
            } elseif ($profile->evaluator_type !== $type
                && $locked->joinedCount($type) >= $locked->maxFor($type)) {
                // Switching kind needs room in the other kind.
                return null;
            }

            $profile->fill([
                'evaluator_type' => $type,
                'name'          => $name,
                'role'          => trim($validated['evaluator_role']),
                'school'        => trim($validated['evaluator_school']),
                'last_login_at' => now(),
            ])->save();

            $locked->forceFill(['last_login_at' => now()])->save();

            return $profile;
        });

        if (! $profile) {
            $code->refresh();
            $limit = $code->maxFor($type);
            $label = $type === EvaluatorAccessCode::TYPE_UNIVERSITY ? 'University' : 'Cooperating school';

            return back()->withInput()->withErrors([
                'evaluator_type' => "This session already has its {$limit} {$label} " . ($limit === 1 ? 'evaluator' : 'evaluators') . '. Ask the supervisor to raise the limit.',
            ]);
        }

        $request->session()->put(EnsureEvaluatorSession::PROFILE_KEY, $profile->id);

        return redirect()->route('evaluator.form');
    }

    public function logout(Request $request)
    {
        $request->session()->forget([EnsureEvaluatorSession::SESSION_KEY, EnsureEvaluatorSession::PROFILE_KEY]);

        return redirect()->route('evaluator.login');
    }
}
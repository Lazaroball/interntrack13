<?php

namespace App\Http\Controllers\Student\Concerns;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shared rules for uploads that were saved on the phone while offline.
 * Used by the student Requirement and Activity controllers.
 *
 * The phone sends `offline_queued_at` (when the student tapped Submit) and `client_uuid`.
 * A queued upload is accepted if it arrives within OFFLINE_MAX_HOURS of that moment and was
 * allowed on that day. The server's own clock decides the arrival time (`submitted_at`).
 */
trait HandlesOfflineSubmissions
{
    protected function offlineMaxHours(): int
    {
        return 48;
    }

    /**
     * Reads and checks `offline_queued_at`.
     *
     * @return array{0: ?Carbon, 1: ?string} [queuedAt, errorMessage]. queuedAt is null for a normal upload.
     */
    protected function offlineWindow(Request $request): array
    {
        $raw = $request->input('offline_queued_at');

        if (! filled($raw)) {
            return [null, null];
        }

        try {
            $queuedAt = Carbon::parse($raw)->setTimezone(config('app.timezone'));
        } catch (\Throwable $e) {
            return [null, 'The saved upload time is not valid. Please upload the file again.'];
        }

        // A little slack for clocks that are a few minutes apart.
        if ($queuedAt->gt(Carbon::now()->addMinutes(5))) {
            return [null, 'The saved upload time is in the future (check the clock of your phone). Please upload the file again.'];
        }

        if ($queuedAt->lt(Carbon::now()->subHours($this->offlineMaxHours()))) {
            return [null, 'This file waited more than ' . $this->offlineMaxHours() . ' hours to upload, so it was not accepted. Ask your coordinator to reopen it, then upload it again.'];
        }

        return [$queuedAt, null];
    }

    /**
     * Runs $callback as if "now" were $asOf. Used so the existing day/week rules judge a queued
     * upload by the day it was queued, not the day it arrived. Always restores the real clock.
     */
    protected function withOfflineClock(?Carbon $asOf, callable $callback)
    {
        if ($asOf === null) {
            return $callback();
        }

        $classes  = [Carbon::class, CarbonImmutable::class, \Illuminate\Support\Carbon::class];
        $previous = [];

        foreach ($classes as $class) {
            $previous[$class] = $class::getTestNow();
            $class::setTestNow($asOf);
        }

        try {
            return $callback();
        } finally {
            foreach ($classes as $class) {
                $class::setTestNow($previous[$class]);
            }
        }
    }

    protected function offlineOk(string $message, string $redirect): JsonResponse
    {
        // Same green message the normal form shows after the redirect.
        session()->flash('success', $message);

        return response()->json(['ok' => true, 'message' => $message, 'redirect' => $redirect]);
    }

    protected function offlineFail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $status);
    }
}

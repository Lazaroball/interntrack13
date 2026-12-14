<?php

namespace App\Services;

use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Decides which texts are really sent, so the TextBee quota is spent only on what matters.
 *
 * queue()  is called when a notice is created. It writes a "pending" row (never throws) and the text is
 *          sent right after the page has answered, so it does not need the scheduler (no waiting time).
 * flush()  also runs every minute (sms:flush) to catch what is still waiting (outside the sending hours,
 *          retries) and sends the due rows, one text per student at a time:
 *          - only between the quiet-hours window (default 8 AM - 8 PM Manila),
 *          - several waiting notices of one student are merged into a single text,
 *          - stops at the per-student daily cap, the daily limit and the monthly limit.
 */
class SmsGate
{
    public static function queue(?Student $student, ?string $event, string $title, string $message): void
    {
        try {
            if (! $student || ! $event) {
                return;
            }

            $settings = SmsSetting::current();

            if (! $settings->enabled || ! $settings->allows($event)) {
                return;
            }

            $student->loadMissing('user');
            $number = SmsService::international($student->mobile_number ?: $student->user?->mobile_number);

            if ($number === null) {
                return;
            }

            // The same text for the same student is never queued twice in 24 hours.
            $duplicate = SmsLog::where('student_id', $student->id)
                ->where('event', $event)
                ->where('message', $message)
                ->whereIn('status', ['pending', 'sent'])
                ->where('created_at', '>=', now()->subDay())
                ->exists();

            if ($duplicate) {
                return;
            }

            SmsLog::create([
                'user_id'    => $student->user_id,
                'student_id' => $student->id,
                'event'      => $event,
                'to'         => $number,
                'title'      => $title,
                'message'    => $message,
                'status'     => 'pending',
                'send_after' => self::inWindow(now(), $settings),
            ]);

            self::sendAfterResponse();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Sends the new text(s) once, right after the response (works without cron). */
    private static function sendAfterResponse(): void
    {
        if (! config('sms.send_after_response', true) || app()->bound('sms.flush_scheduled')) {
            return;
        }

        app()->instance('sms.flush_scheduled', true);

        app()->terminating(function () {
            app()->forgetInstance('sms.flush_scheduled');

            try {
                app(self::class)->flush();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** Sends every due text. Returns how many were sent, failed, skipped, merged or moved to later. */
    public function flush(int $limit = 50): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'merged' => 0, 'later' => 0];
        $settings = SmsSetting::current();

        if (! $settings->enabled) {
            return $stats;
        }

        $due = SmsLog::where('status', 'pending')
            ->where('send_after', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($due->groupBy(fn ($row) => $row->user_id ?? 'student-' . $row->student_id) as $rows) {
            $this->deliver($rows, $settings, $stats);
        }

        return $stats;
    }

    /** Texts sent this calendar month (Manila time). Merged texts count once. */
    public static function sentThisMonth(): int
    {
        return SmsLog::sent()->where('sent_at', '>=', self::now()->startOfMonth()->setTimezone(config('app.timezone')))->count();
    }

    public static function sentToday(?int $userId = null): int
    {
        return SmsLog::sent()
            ->where('sent_at', '>=', self::now()->startOfDay()->setTimezone(config('app.timezone')))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->count();
    }

    /** "InternTrack: ..." cut to one text (160 characters, plain characters only). */
    public static function fit(string $body): string
    {
        $text = Str::ascii(config('sms.prefix') . ': ' . trim(preg_replace('/\s+/', ' ', $body)));
        $max  = (int) config('sms.max_length', 160);

        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 3)) . '...';
    }

    /** Moves a time into the allowed sending hours: too early -> opening time, too late -> opening time tomorrow. */
    public static function inWindow(Carbon $time, SmsSetting $settings): Carbon
    {
        $local = $time->copy()->setTimezone(config('sms.timezone'));
        [$sh, $sm] = array_map('intval', explode(':', $settings->quiet_start));
        [$eh, $em] = array_map('intval', explode(':', $settings->quiet_end));

        $open  = $local->copy()->setTime($sh, $sm);
        $close = $local->copy()->setTime($eh, $em);

        if ($local->lt($open)) {
            $local = $open;
        } elseif ($local->gte($close)) {
            $local = $open->addDay();
        }

        return $local->setTimezone(config('app.timezone'));
    }

    private static function now(): Carbon
    {
        return now(config('sms.timezone'));
    }

    private function deliver($rows, SmsSetting $settings, array &$stats): void
    {
        $first = $rows->first();

        // Outside the allowed hours: try again at opening time.
        $allowed = self::inWindow(now(), $settings);
        if ($allowed->gt(now()->addSecond())) {
            SmsLog::whereIn('id', $rows->pluck('id'))->update(['send_after' => $allowed]);
            $stats['later'] += $rows->count();

            return;
        }

        // The student already read it in the app: no text is needed.
        $user = $first->user_id ? User::find($first->user_id) : null;
        $rows = $rows->reject(function (SmsLog $row) use ($user, &$stats) {
            if ($user && $user->notifications()->whereNotNull('read_at')->where('data->title', $row->title)
                ->where('created_at', '>=', $row->created_at->copy()->subMinute())->exists()) {
                $this->mark($row, 'skipped', 'Already read in the app');
                $stats['skipped']++;

                return true;
            }

            return false;
        })->values();

        if ($rows->isEmpty()) {
            return;
        }

        if ($settings->monthly_limit > 0 && self::sentThisMonth() >= $settings->monthly_limit) {
            $rows->each(fn ($r) => $this->mark($r, 'skipped', 'Monthly limit reached'));
            $stats['skipped'] += $rows->count();

            return;
        }

        // The daily limit of the whole system: wait for tomorrow.
        if (self::sentToday() >= $settings->daily_limit) {
            $tomorrow = self::inWindow(self::now()->addDay()->startOfDay(), $settings);
            SmsLog::whereIn('id', $rows->pluck('id'))->update(['send_after' => $tomorrow]);
            $stats['later'] += $rows->count();

            return;
        }

        if ($first->user_id && self::sentToday($first->user_id) >= $settings->per_student_daily) {
            $rows->each(fn ($r) => $this->mark($r, 'skipped', 'Daily limit per student reached'));
            $stats['skipped'] += $rows->count();

            return;
        }

        $lead = $rows->first();
        $text = $rows->count() === 1
            ? self::fit($lead->message)
            : self::fit($rows->count() . ' updates: ' . $rows->pluck('title')->unique()->implode('; ') . '. Open the app for details.');

        try {
            app(SmsService::class)->send($lead->to, $text);
        } catch (\Throwable $e) {
            $this->retryOrFail($rows, $e, $stats);

            return;
        }

        $lead->forceFill([
            'status'   => 'sent',
            'sent_at'  => now(),
            'message'  => $text,
            'reason'   => null,
            'attempts' => $lead->attempts + 1,
        ])->save();
        $stats['sent']++;

        foreach ($rows->slice(1) as $row) {
            $this->mark($row, 'merged', 'Sent together with another notice');
            $stats['merged']++;
        }
    }

    private function retryOrFail($rows, \Throwable $e, array &$stats): void
    {
        report($e);

        foreach ($rows as $row) {
            $row->attempts++;
            $reason = Str::limit($e->getMessage(), 240);

            if ($row->attempts < 3) {
                $row->forceFill(['reason' => $reason, 'send_after' => now()->addMinutes(10)])->save();
            } else {
                $row->forceFill(['status' => 'failed', 'reason' => $reason])->save();
                $stats['failed']++;
            }
        }
    }

    private function mark(SmsLog $row, string $status, string $reason): void
    {
        $row->forceFill(['status' => $status, 'reason' => $reason])->save();
    }
}

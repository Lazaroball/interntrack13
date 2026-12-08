<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Services\SmsGate;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The admin switches SMS on or off, picks the events that send a text, and watches the TextBee quota. */
class SmsController extends Controller
{
    public function edit()
    {
        $settings = SmsSetting::current();

        return view('admin.sms.edit', [
            'settings'   => $settings,
            'events'     => config('sms.events'),
            'allowed'    => $settings->events ?? array_keys(config('sms.events')),
            'configured' => SmsService::configured(),
            'driver'     => config('sms.driver'),
            'month'      => SmsGate::sentThisMonth(),
            'today'      => SmsGate::sentToday(),
            'pending'    => SmsLog::where('status', 'pending')->count(),
            'logs'       => SmsLog::latest('id')->limit(30)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'events'            => ['nullable', 'array'],
            'events.*'          => ['string', 'in:' . implode(',', array_keys(config('sms.events')))],
            'per_student_daily' => ['required', 'integer', 'min:1', 'max:10'],
            'daily_limit'       => ['required', 'integer', 'min:1', 'max:1000'],
            'monthly_limit'     => ['required', 'integer', 'min:0', 'max:100000'],
            'quiet_start'       => ['required', 'date_format:H:i'],
            'quiet_end'         => ['required', 'date_format:H:i', 'after:quiet_start'],
            'delay_minutes'     => ['required', 'integer', 'min:0', 'max:60'],
        ], [
            'quiet_end.after' => 'The last sending time must be later than the first sending time.',
        ]);

        SmsSetting::current()->update([
            'enabled'           => $request->boolean('enabled'),
            'events'            => array_values($data['events'] ?? []),
            'per_student_daily' => $data['per_student_daily'],
            'daily_limit'       => $data['daily_limit'],
            'monthly_limit'     => $data['monthly_limit'],
            'quiet_start'       => $data['quiet_start'],
            'quiet_end'         => $data['quiet_end'],
            'delay_minutes'     => $data['delay_minutes'],
        ]);

        ActivityLog::record('update', 'sms_settings', 'SMS settings updated (' . ($request->boolean('enabled') ? 'on' : 'off') . ').');

        return back()->with('success', 'SMS settings saved.');
    }

    /** Sends one text right now so the admin can see whether the phone and the API key work. */
    public function test(Request $request)
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:20']]);

        $number = SmsService::international($data['number']);

        if ($number === null) {
            return back()->withErrors(['number' => 'Enter a valid mobile number, for example 09123456789.']);
        }

        $text = SmsGate::fit('This is a test text from the admin SMS page.');

        try {
            app(SmsService::class)->send($number, $text);
            $status = 'sent';
            $reason = null;
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
            $reason = Str::limit($e->getMessage(), 240);
        }

        SmsLog::create([
            'user_id'  => $request->user()->id,
            'event'    => 'test',
            'to'       => $number,
            'title'    => 'Test',
            'message'  => $text,
            'status'   => $status,
            'reason'   => $reason,
            'attempts' => 1,
            'sent_at'  => $status === 'sent' ? now() : null,
        ]);

        return $status === 'sent'
            ? back()->with('success', "Test text sent to {$number}. It counts as one text of your TextBee quota.")
            : back()->withErrors(['number' => "The test text failed: {$reason}"]);
    }
}

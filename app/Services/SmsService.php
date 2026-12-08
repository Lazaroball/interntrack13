<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Sends one text to a Philippine mobile number through the TextBee Android gateway. */
class SmsService
{
    /** Throws if the gateway refuses the text. */
    public function send(string $number, string $message): void
    {
        $number = self::international($number);

        if ($number === null) {
            throw new RuntimeException('Not a valid Philippine mobile number.');
        }

        match (config('sms.driver')) {
            'log'     => Log::info('SMS (not sent, log driver)', ['to' => $number, 'message' => $message]),
            'textbee' => $this->textbee($number, $message),
            default   => throw new RuntimeException('Unknown SMS driver: ' . config('sms.driver')),
        };
    }

    /** True when the driver has what it needs to send (the log driver always does). */
    public static function configured(): bool
    {
        return match (config('sms.driver')) {
            'log'     => true,
            'textbee' => filled(config('sms.textbee.api_key')),
            default   => false,
        };
    }

    /** 09123456789, 9123456789 or +639123456789 -> +639123456789. Anything else -> null. */
    public static function international(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';

        return preg_match('/^(?:63|0)?(9\d{9})$/', $digits, $m) ? '+63' . $m[1] : null;
    }

    private function textbee(string $number, string $message): void
    {
        if (blank(config('sms.textbee.api_key'))) {
            throw new RuntimeException('TEXTBEE_API_KEY is missing in .env.');
        }

        // deviceId is optional: without it TextBee uses the default (or most recently active) device.
        Http::withHeaders(['x-api-key' => (string) config('sms.textbee.api_key')])
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.textbee.dev/api/v1/gateway/send-sms', array_filter([
                'recipients' => [$number],
                'message'    => $message,
                'deviceId'   => config('sms.textbee.device_id'),
            ]))
            ->throw();
    }
}

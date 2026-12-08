<?php

namespace App\Console\Commands;

use App\Services\SmsGate;
use Illuminate\Console\Command;

/** Runs every minute: sends the texts that are due (see SmsGate for the rules). */
class FlushSms extends Command
{
    protected $signature = 'sms:flush';

    protected $description = 'Send the queued SMS that are due.';

    public function handle(SmsGate $gate): int
    {
        $s = $gate->flush();

        if (array_sum($s) > 0) {
            $this->line("SMS: {$s['sent']} sent, {$s['merged']} merged, {$s['skipped']} skipped, {$s['failed']} failed, {$s['later']} moved to later.");
        }

        return self::SUCCESS;
    }
}

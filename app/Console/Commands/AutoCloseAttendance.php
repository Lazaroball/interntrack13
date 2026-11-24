<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class AutoCloseAttendance extends Command
{
    protected $signature = 'attendance:auto-close';

    protected $description = 'Close sessions still running at 6:00 PM, expire entries waiting more than 15 days and mark day-10 reminders (Philippines time).';

    public function handle(AttendanceService $attendance): int
    {
        $closed   = $attendance->autoCloseStale();
        $expired  = $attendance->expireStale();
        $reminded = $attendance->sendDueReminders();

        $this->info("Closed {$closed} session(s), expired {$expired} entr(ies), marked {$reminded} reminder(s).");

        return self::SUCCESS;
    }
}
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:auto-close')
    ->everyMinute()
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

    Schedule::command('heads:expire-temporary')
    ->hourly()
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

    // Stage reminders (starts soon, ends in 7 days) and the "no block" reminder to Program Heads.
    Schedule::command('terms:remind')
    ->dailyAt('08:00')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

    // A week after the admin's end date: close the stage and archive the students who finished it.
    Schedule::command('terms:close-ended')
    ->dailyAt('01:30')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

    Schedule::command('students:archive-completed')
    ->dailyAt('01:00')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

// Sends the queued SMS (TextBee). Needs the scheduler: php artisan schedule:run every minute.
Schedule::command('sms:flush')
    ->everyMinute()
    ->timezone('Asia/Manila')
    ->withoutOverlapping();

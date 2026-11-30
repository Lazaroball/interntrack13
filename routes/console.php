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

    Schedule::command('students:archive-completed')
    ->dailyAt('01:00')
    ->timezone('Asia/Manila')
    ->withoutOverlapping();
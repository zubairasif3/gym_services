<?php

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    /** @var ClosureCommand $this */
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule appointment reminders to run hourly
Schedule::command('appointments:send-reminders')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Inbound Google Calendar sync fallback (webhooks are best-effort on cPanel).
Schedule::command('google-calendar:sync')
    ->everyTenMinutes()
    ->withoutOverlapping();

// Google push channels expire after about a week; renew those due within 24 hours.
Schedule::command('google-calendar:renew-webhooks')
    ->hourly()
    ->withoutOverlapping();

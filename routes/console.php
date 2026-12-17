<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Schedule::command('gps:process-exceptions')
    ->twiceDaily(0, 12)
    ->withoutOverlapping();

// Balance sync: every minute, start a run whose start time has arrived, resume a paused run once
// the API answers again, and close a run whose end time has passed (06:00 for the overnight window,
// 12 hours after a "Check now").
Schedule::command('balance:dispatch-run')->everyMinute()->withoutOverlapping();
Schedule::command('balance:resume-paused')->everyMinute()->withoutOverlapping();
Schedule::command('balance:close-run')->everyMinute()->withoutOverlapping();

// Book the 18:00-06:00 balance sync window when the last run is ~48 hours old
// (BALANCE_SYNC_INTERVAL_HOURS; 0 turns it off). Runs before 18:00 so it books the same evening.
Schedule::command('balance:auto-schedule')->dailyAt('17:00')->withoutOverlapping();
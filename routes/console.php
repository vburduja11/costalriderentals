<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ChimiCloud has cron but no always-on worker: every minute, work the queue (PDFs, emails) and stop when empty.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('holds:release-expired')->everyMinute()->withoutOverlapping();
Schedule::command('bookings:expire-unpaid')->everyMinute()->withoutOverlapping();
Schedule::command('licenses:purge')->dailyAt('03:15');
Schedule::command('deposits:check')->hourly()->withoutOverlapping();
Schedule::command('alerts:deposits')->hourlyAt(20)->withoutOverlapping();
Schedule::command('reminders:pickup')->everyFifteenMinutes()->withoutOverlapping();

// Spec I8 retention: webhook payloads 90 days, email logs a year, expired holds and access codes a day; activity log two years.
Schedule::command('model:prune')->dailyAt('03:30');
Schedule::command('activitylog:clean')->dailyAt('03:45');

// Spec I8: nightly encrypted backup of the database and private files, kept 30 days.
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('01:30');
Schedule::command('backup:monitor')->dailyAt('08:00');

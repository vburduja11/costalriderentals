<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('holds:release-expired')->everyMinute()->withoutOverlapping();
Schedule::command('bookings:expire-unpaid')->everyMinute()->withoutOverlapping();
Schedule::command('licenses:purge')->dailyAt('03:15');
Schedule::command('deposits:check')->hourly()->withoutOverlapping();
Schedule::command('alerts:deposits')->hourlyAt(20)->withoutOverlapping();
Schedule::command('reminders:pickup')->everyFifteenMinutes()->withoutOverlapping();

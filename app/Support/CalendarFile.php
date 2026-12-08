<?php

namespace App\Support;

use App\Models\Reservation;
use Carbon\CarbonInterface;

/** An .ics file for the pickup and return (spec I5 "add-to-calendar file, generated in-house"). */
final class CalendarFile
{
    public static function for(Reservation $r, string $place): string
    {
        $esc = fn (string $s) => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $s);
        $utc = fn (CarbonInterface $at) => $at->copy()->utc()->format('Ymd\THis\Z');
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $name = (string) config('site.name', 'Coastal Ride Rentals');
        $event = fn (string $kind, CarbonInterface $at) => implode("\r\n", [
            'BEGIN:VEVENT',
            'UID:'.$r->public_id.'-'.strtolower($kind).'@'.$host,
            'DTSTAMP:'.$utc(now()),
            'DTSTART:'.$utc($at),
            'DTEND:'.$utc($at->copy()->addMinutes(30)),
            'SUMMARY:'.$esc("{$name} {$kind} · #{$r->number}"),
            'LOCATION:'.$esc($place),
            'DESCRIPTION:'.$esc("{$kind} for booking #{$r->number}. Bring your driver's license and the card you booked with. Questions: ".config('site.phone')),
            'END:VEVENT',
        ]);

        return implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.$esc($name).'//Bookings//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            $event('Pickup', $r->pickup_at), $event('Return', $r->return_at), 'END:VCALENDAR'])."\r\n";
    }
}

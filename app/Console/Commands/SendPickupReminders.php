<?php

namespace App\Console\Commands;

use App\Domain\Settings\Policy;
use App\Enums\ReservationStatus;
use App\Mail\PickupReminder;
use App\Models\Reservation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('reminders:pickup')]
#[Description('Email the pickup reminder to renters whose pickup is coming up (Settings › Business details)')]
class SendPickupReminders extends Command
{
    public function handle(Policy $policy): int
    {
        $hours = max(1, (int) ($policy->value('system.pickup_reminder_hours') ?? 24));
        $sent = 0;
        Reservation::with('customer')->where('status', ReservationStatus::Confirmed)->whereNull('reminder_sent_at')
            ->whereBetween('pickup_at', [now(), now()->addHours($hours)])
            ->where('confirmed_at', '<', now()->subHour()) // just booked: the confirmation already says it all
            ->each(function (Reservation $r) use (&$sent) {
                if ($r->customer?->email) {
                    Mail::to($r->customer->email)->queue(new PickupReminder($r->id));
                    $sent++;
                }
                $r->forceFill(['reminder_sent_at' => now()])->saveQuietly();
            });
        $this->info("Sent {$sent} pickup ".str('reminder')->plural($sent).'.');

        return self::SUCCESS;
    }
}

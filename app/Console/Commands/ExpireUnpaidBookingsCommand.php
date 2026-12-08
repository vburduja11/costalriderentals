<?php

namespace App\Console\Commands;

use App\Domain\Payments\Actions\ExpireUnpaidBookings;
use Illuminate\Console\Command;

/** Runs every minute: frees cars whose online booking was not paid in time. */
class ExpireUnpaidBookingsCommand extends Command
{
    protected $signature = 'bookings:expire-unpaid';

    protected $description = 'Cancel online bookings whose payment window has passed';

    public function handle(ExpireUnpaidBookings $expire): int
    {
        $this->info('Cancelled '.$expire->run().' unpaid bookings.');

        return self::SUCCESS;
    }
}

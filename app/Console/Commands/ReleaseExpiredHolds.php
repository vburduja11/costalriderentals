<?php

namespace App\Console\Commands;

use App\Models\ReservationHold;
use Illuminate\Console\Command;

/** Runs every minute. Expired holds already stop counting; this tidies them up. */
class ReleaseExpiredHolds extends Command
{
    protected $signature = 'holds:release-expired';

    protected $description = 'Mark checkout holds that ran out of time as released';

    public function handle(): int
    {
        $count = ReservationHold::whereNull('released_at')->whereNull('reservation_id')
            ->where('expires_at', '<=', now())
            ->update(['released_at' => now()]);

        $this->info("Released {$count} expired holds.");

        return self::SUCCESS;
    }
}

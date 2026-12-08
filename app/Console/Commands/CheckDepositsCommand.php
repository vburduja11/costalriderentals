<?php

namespace App\Console\Commands;

use App\Domain\Deposits\Actions\CheckDeposits;
use Illuminate\Console\Command;

/** Hourly: renews, releases and checks security deposit holds (rules 10 and 11). */
class CheckDepositsCommand extends Command
{
    protected $signature = 'deposits:check';

    protected $description = 'Renew, release and check security deposit holds';

    public function handle(CheckDeposits $check): int
    {
        $done = $check->run();
        $this->info("Renewed {$done['renewed']}, released {$done['released']}, expired {$done['expired']}.");

        return self::SUCCESS;
    }
}

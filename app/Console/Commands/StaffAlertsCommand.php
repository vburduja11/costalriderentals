<?php

namespace App\Console\Commands;

use App\Domain\Operations\StaffAlerts;
use Illuminate\Console\Command;

class StaffAlertsCommand extends Command
{
    protected $signature = 'alerts:deposits';

    protected $description = 'Tell staff about deposit holds on cars still out that end within 48 hours';

    public function handle(StaffAlerts $alerts): int
    {
        $this->info($alerts->depositsExpiring().' alert(s) sent.');

        return self::SUCCESS;
    }
}

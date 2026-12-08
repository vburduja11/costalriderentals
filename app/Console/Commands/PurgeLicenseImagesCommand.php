<?php

namespace App\Console\Commands;

use App\Domain\Drivers\LicenseVault;
use App\Domain\Settings\Policy;
use App\Models\LicenseImage;
use Illuminate\Console\Command;

/** Spec I8 retention: deletes license photo files whose time is up. The row stays as a record of the review. */
class PurgeLicenseImagesCommand extends Command
{
    protected $signature = 'licenses:purge';

    protected $description = 'Delete license photos past their retention date (Policy 4) and photos from unfinished checkouts';

    public function handle(LicenseVault $vault, Policy $policy): int
    {
        $due = LicenseImage::whereNull('purged_at')->whereNotNull('purge_after')->where('purge_after', '<=', now())->get();

        $days = $policy->value('system.abandoned_license_upload_days');
        $abandoned = is_numeric($days)
            ? LicenseImage::whereNull('purged_at')->whereNull('driver_id')->where('uploaded_at', '<=', now()->subDays((int) $days))->get()
            : collect();

        $due->each(fn (LicenseImage $i) => $vault->purge($i));
        $abandoned->each(fn (LicenseImage $i) => $vault->destroy($i));

        $this->info("Deleted {$due->count()} past retention and {$abandoned->count()} from unfinished checkouts.");

        return self::SUCCESS;
    }
}

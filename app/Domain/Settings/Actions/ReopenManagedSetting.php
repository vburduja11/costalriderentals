<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;

/**
 * Something behind an approved managed value changed (a deposit, a price, a fee,
 * opening hours): send it back to the owner. Unrelated edits (a name) never call this.
 */
final class ReopenManagedSetting
{
    public function run(string $key): void
    {
        $setting = Setting::where('key', $key)->first();

        if ($setting === null || ! $setting->status->isApproved()) {
            return;
        }

        $definition = PolicyCatalog::setting($key);
        $status = $definition->policyNumber !== null
            ? PolicyCatalog::rule($definition->policyNumber)->initialStatus
            : $definition->initialStatus;

        $setting->forceFill([
            'status' => $status->isApproved() ? SettingStatus::NeedsClientApproval : $status,
            'approved_by' => null,
            'approved_at' => null,
            'updated_by' => auth()->id(),
        ])->save();
    }
}

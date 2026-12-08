<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffPermission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Owner only: approves a single non-rule setting (rule settings use ApproveRule). */
final class ApproveSetting
{
    public function __construct(private ApproveRule $approveRule) {}

    public function run(User $by, string $key): void
    {
        $definition = PolicyCatalog::setting($key);

        if ($definition->policyNumber !== null) {
            $this->approveRule->run($by, $definition->policyNumber);

            return;
        }

        if (! $by->can(StaffPermission::ApproveBusinessRules->value)) {
            throw new AuthorizationException('Only the owner can approve settings.');
        }

        $setting = Setting::where('key', $key)->firstOrFail();

        if ($setting->value === null) {
            throw ValidationException::withMessages([$key => 'Choose a value before approving.']);
        }

        $setting->forceFill([
            'status' => SettingStatus::Approved,
            'approved_by' => $by->id,
            'approved_at' => now(),
        ])->save();
    }
}

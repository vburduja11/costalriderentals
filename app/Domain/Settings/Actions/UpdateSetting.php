<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleGroup;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingValidator;
use App\Enums\StaffPermission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Saves one setting. Rule settings go through UpdateRule. Business details are
 * facts, not policy, so they need no approval; system switches do.
 */
final class UpdateSetting
{
    public function __construct(private SettingValidator $validator, private UpdateRule $updateRule) {}

    public function run(User $by, string $key, mixed $value): void
    {
        $definition = PolicyCatalog::setting($key);

        if ($definition->policyNumber !== null) {
            $this->updateRule->run($by, $definition->policyNumber, [$key => $value]);

            return;
        }

        if (! $by->can(StaffPermission::EditBusinessRules->value)) {
            throw new AuthorizationException('You cannot change settings.');
        }

        $value = $this->validator->validate([$key => $value], [$key])[$key];
        $setting = Setting::where('key', $key)->firstOrFail();

        if ($setting->value === $value && $setting->status !== SettingStatus::NotConfigured) {
            return;
        }

        $status = match (true) {
            $definition->group !== RuleGroup::Business => SettingStatus::NeedsClientApproval,
            $value === null => SettingStatus::NotConfigured,
            default => SettingStatus::Approved,
        };

        $setting->forceFill([
            'value' => $value,
            'status' => $status,
            'updated_by' => $by->id,
            'approved_by' => $status->isApproved() ? $by->id : null,
            'approved_at' => $status->isApproved() ? now() : null,
        ])->save();
    }
}

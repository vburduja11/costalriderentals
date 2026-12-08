<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingDefinition;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingType;
use App\Enums\StaffPermission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Owner only: approves every setting of a rule once it has its answers. */
final class ApproveRule
{
    public function __construct(private Policy $policy) {}

    public function run(User $by, int $number): void
    {
        if (! $by->can(StaffPermission::ApproveBusinessRules->value)) {
            throw new AuthorizationException('Only the owner can approve business rules.');
        }

        $rule = PolicyCatalog::rule($number);

        if ($rule->managedOn !== null) {
            // The values (e.g. deposit per vehicle type) live on another screen,
            // which approves them once it exists.
            throw ValidationException::withMessages([
                $rule->keys()[0] => "Set and approve this on {$rule->managedOn}.",
            ]);
        }

        $missing = collect($rule->settings)
            ->filter(fn (SettingDefinition $d) => $this->isRequired($d) && $this->policy->value($d->key) === null)
            ->mapWithKeys(fn (SettingDefinition $d) => [$d->key => "Fill in \"{$d->label}\" before approving."])
            ->all();

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        DB::transaction(fn () => Setting::whereIn('key', $rule->keys())->lockForUpdate()->get()
            ->each(fn (Setting $s) => $s->forceFill([
                'status' => SettingStatus::Approved,
                'approved_by' => $by->id,
                'approved_at' => now(),
            ])->save()));
    }

    private function isRequired(SettingDefinition $d): bool
    {
        if ($d->optional || $d->type === SettingType::ManagedElsewhere) {
            return false;
        }

        foreach ($d->requiredWhen as $otherKey => $expected) {
            if ($this->policy->value($otherKey) !== $expected) {
                return false;
            }
        }

        return true;
    }
}

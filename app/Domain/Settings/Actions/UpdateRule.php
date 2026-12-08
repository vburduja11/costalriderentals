<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingValidator;
use App\Enums\StaffPermission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Saves new values for one business rule. A change always goes back to the
 * owner: the rule becomes "Needs client approval" until they approve it.
 */
final class UpdateRule
{
    public function __construct(private SettingValidator $validator) {}

    /** @param array<string, mixed> $values setting key => value */
    public function run(User $by, int $number, array $values): void
    {
        if (! $by->can(StaffPermission::EditBusinessRules->value)) {
            throw new AuthorizationException('You cannot change business rules.');
        }

        $rule = PolicyCatalog::rule($number);
        $values = $this->validator->validate($values, $rule->keys());

        DB::transaction(function () use ($by, $rule, $values) {
            $changed = false;

            foreach ($values as $key => $value) {
                $setting = Setting::where('key', $key)->lockForUpdate()->firstOrFail();
                if ($setting->value !== $value) {
                    $setting->forceFill(['value' => $value, 'updated_by' => $by->id])->save();
                    $changed = true;
                }
            }

            if ($changed) {
                Setting::whereIn('key', $rule->keys())->get()->each(fn (Setting $s) => $s->forceFill([
                    'status' => SettingStatus::NeedsClientApproval,
                    'approved_by' => null,
                    'approved_at' => null,
                ])->save());
            }
        });
    }
}

<?php

namespace Database\Seeders;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleDefinition;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Syncs the settings table with PolicyCatalog. Safe to re-run: labels and
 * types are refreshed, but stored values and approvals are never touched.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PolicyCatalog::allSettings() as $definition) {
            $rule = $definition->policyNumber ? PolicyCatalog::rule($definition->policyNumber) : null;

            $setting = Setting::firstOrNew(['key' => $definition->key]);

            $setting->fill([
                'group' => $definition->group->value,
                'policy_number' => $definition->policyNumber,
                'label' => $rule instanceof RuleDefinition ? "{$rule->title}: {$definition->label}" : $definition->label,
                'help' => $definition->help ?? $rule?->paperHint,
                'type' => $definition->type->value,
            ]);

            if (! $setting->exists) {
                $setting->value = $definition->initialValue;
                $setting->status = $definition->initialStatus;
            }

            $setting->save();
        }
    }
}

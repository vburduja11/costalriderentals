<?php

namespace App\Domain\Settings\Managed;

use App\Filament\Pages\Settings\TaxesAndFees as TaxesAndFeesPage;
use App\Models\Fee;
use App\Models\TaxRate;

/** Policy 13: sales taxes and fixed surcharges. */
final class TaxesAndFees implements ManagedSetting
{
    public function screen(): string
    {
        return 'Settings › Taxes and fees';
    }

    public function url(): string
    {
        return TaxesAndFeesPage::getUrl();
    }

    public function missing(): array
    {
        return TaxRate::where('is_active', true)->exists() ? [] : ['Add at least one tax on Settings › Taxes and fees.'];
    }

    public function summary(): string
    {
        $taxes = TaxRate::where('is_active', true)->count();
        $fees = Fee::where('is_active', true)->count();

        return trans_choice(':count tax|:count taxes', $taxes).', '.trans_choice(':count fee|:count fees', $fees);
    }

    /** @return array<array-key, mixed> */
    public function snapshot(): array
    {
        return [
            'taxes' => TaxRate::where('is_active', true)->orderBy('sort')->get()->map(fn (TaxRate $t) => $t->only(['name', 'rate_bps', 'applies_to']))->all(),
            'fees' => Fee::where('is_active', true)->orderBy('sort')->get()->map(fn (Fee $f) => [...$f->only(['key', 'label', 'amount_cents', 'taxable']), 'per' => $f->per->value])->all(),
        ];
    }
}

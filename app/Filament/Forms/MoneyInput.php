<?php

namespace App\Filament\Forms;

use App\Support\Money;
use Filament\Forms\Components\TextInput;

/** A dollars field that reads and writes a *_cents column. */
final class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('$')
            ->inputMode('decimal')
            ->placeholder('Not set')
            ->rule('regex:/^\$?\d{1,3}(,?\d{3})*(\.\d{1,2})?$/')
            ->validationMessages(['regex' => 'Enter an amount like 12 or 12.50.'])
            ->formatStateUsing(fn ($state) => is_int($state) ? Money::toInput($state) : $state)
            ->dehydrateStateUsing(fn ($state) => Money::toCents($state));
    }
}

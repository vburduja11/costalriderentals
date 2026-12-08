<?php

use Filament\Facades\Filament;
use Filament\Support\Colors\Color;

it('brands the admin panel for Coastal Ride Rentals', function () {
    $panel = Filament::getPanel('admin');

    expect($panel->getBrandName())->toBe('Coastal Ride Rentals')
        ->and($panel->getPath())->toBe('admin')
        ->and($panel->getViteTheme())->toContain('resources/css/filament/admin/theme.css');
});

it('uses the Figma teal as the primary colour', function () {
    $primary = Filament::getPanel('admin')->getColors()['primary'];

    expect($primary)->toBeArray()->toHaveKey(500);
});

it('groups navigation the way the Figma side menu does', function () {
    $groups = collect(Filament::getPanel('admin')->getNavigationGroups())
        ->map(fn ($g) => is_string($g) ? $g : $g->getLabel())->all();

    expect($groups)->toBe(['Operations', 'Fleet & customers', 'Finance & system']);
});

it('keeps white text readable on primary buttons (WCAG AA)', function () {
    $primary = Filament::getPanel('admin')->getColors()['primary'];

    expect(Color::isTextContrastRatioAccessible($primary[600], 'oklch(1 0 0)'))->toBeTrue()
        ->and(Color::convertToHex($primary[500]))->toBe('#008fa5');
});

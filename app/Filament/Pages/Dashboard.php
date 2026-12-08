<?php

namespace App\Filament\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

/**
 * Figma "Operations Dashboard". The greeting is live now; "Next up", today's
 * counts, schedule and "Needs you" arrive with bookings (phase 11).
 */
class Dashboard extends BaseDashboard
{
    // Figma "Icon/grid"
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    public function getHeader(): ?View
    {
        /** @var User $user */
        $user = auth()->user();
        $now = now();

        return view('filament.pages.dashboard-header', [
            'date' => $now->format('l, F j'),
            'greeting' => match (true) {
                $now->hour < 12 => 'Good morning',
                $now->hour < 17 => 'Good afternoon',
                default => 'Good evening',
            },
            'firstName' => strtok($user->name, ' ') ?: $user->name,
        ]);
    }

    public function getTitle(): string
    {
        return 'Dashboard';
    }
}

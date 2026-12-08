<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsIconAlias;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            ->brandName('Coastal Ride Rentals')
            ->brandLogo(fn () => view('filament.admin.brand'))
            ->brandLogoHeight('5.5rem')
            // Staff must use an authenticator app (with recovery codes); an
            // emailed code is the backup. Spec I4 / I8.
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->recoverable()
                    ->brandName('Coastal Ride Rentals'),
                EmailAuthentication::make(),
            ], isRequired: fn (): bool => app()->isProduction() || config('coastal.admin_mfa_required'))
            // Figma "Coastal" + "Admin Accents" tokens.
            ->colors([
                'primary' => self::tealPalette(),
                'danger' => Color::hex('#b42318'),  // status/error
                'warning' => Color::hex('#f2b33d'), // accent/gold
                'success' => Color::hex('#0f7a43'), // status/success
                'info' => Color::hex('#2f6fe4'),    // accent/blue
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            ->darkMode(false) // the design is light only
            ->maxContentWidth(Width::Full)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->sidebarWidth('16.5rem') // 264 px desktop sidebar (Figma)
            ->sidebarCollapsibleOnDesktop()
            // Figma side menu groups: Operations, Fleet & Customers, Finance & System.
            ->navigationGroups([
                NavigationGroup::make('Operations'),
                NavigationGroup::make('Fleet & customers'),
                NavigationGroup::make('Finance & system'),
            ])
            ->databaseNotifications()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix('⌘ K')
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): View => view('filament.admin.topbar-location'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => view('filament.admin.sidebar-card'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->bootUsing(fn () => FilamentIcon::register([
                // Figma "Icon/menu" on the top-bar menu button.
                PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON => Heroicon::OutlinedBars3,
                PanelsIconAlias::SIDEBAR_EXPAND_BUTTON => Heroicon::OutlinedBars3,
            ]))
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * Filament's generated scale is far more saturated than the Figma teal, so the
     * shades staff actually see are pinned to Figma tokens. Buttons use 600:
     * teal/700 keeps white button text at WCAG AA contrast (teal/500 does not).
     *
     * @return array<int, string>
     */
    private static function tealPalette(): array
    {
        return array_replace(Color::hex('#008fa5'), [
            50 => Color::convertToOklch('#f5f9fb'),  // neutral/50
            100 => Color::convertToOklch('#e3f6f8'), // aqua/100
            400 => Color::convertToOklch('#42c7d5'), // aqua
            500 => Color::convertToOklch('#008fa5'), // teal/500
            600 => Color::convertToOklch('#006f80'), // teal/700
            700 => Color::convertToOklch('#005a68'),
        ]);
    }
}

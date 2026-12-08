<?php

namespace App\Filament\Resources\Addons\Pages;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\TripWindow;
use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Enums\StaffPermission;
use App\Filament\Pages\Settings\RuleSetup;
use App\Filament\Resources\Addons\AddonResource;
use App\Models\Addon;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/** Card view of the extras, with how many are free today (Figma 173:8126). */
class ListAddons extends Page
{
    protected static string $resource = AddonResource::class;

    protected string $view = 'filament.extras.list-addons';

    protected static ?string $title = 'Extras & equipment';

    public static function canAccess(array $parameters = []): bool
    {
        return AddonResource::canViewAny();
    }

    public function getSubheading(): string
    {
        return 'Child seats, beach gear and other add-ons. See how many are free each day.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [AddonResource::getUrl() => 'Extras & Equipment'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approvePrices')
                ->label('Approve prices')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->visible(fn () => auth()->user()?->can(StaffPermission::ApproveBusinessRules->value))
                ->requiresConfirmation()
                ->modalHeading('Approve every extra’s price?')
                ->modalDescription('Policy 25. The booking site and agreements start charging these prices.')
                ->action(function () {
                    /** @var User $user */
                    $user = auth()->user();
                    try {
                        app(ApproveRule::class)->run($user, 25);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Not ready to approve')->body(implode(' ', $e->validator->errors()->all()))->danger()->send();

                        return;
                    }
                    Notification::make()->title('Extras prices approved.')->success()->send();
                }),
            Action::make('create')
                ->label('Add extra')
                ->icon(Heroicon::OutlinedPlus)
                ->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->visible(fn () => AddonResource::canCreate())
                ->url(AddonResource::getUrl('create')),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);
        $pricesApproved = $policy->isRuleApproved(25);
        $canEdit = AddonResource::canCreate();

        $availability = app(AvailabilityService::class);
        $today = TripWindow::fromLocal(now()->startOfDay(), now()->endOfDay());

        $cards = Addon::active()->with('units')->orderBy('sort')->orderBy('name')->get()->map(function (Addon $a) use ($pricesApproved, $canEdit, $availability, $today) {
            $total = $a->countedUnits();
            $free = $availability->freeUnits($a, $today) ?? 0;

            return [
                'addon' => $a,
                'icon' => AddonResource::ICONS[$a->icon][0] ?? 'heroicon-o-gift',
                'tracks' => $a->tracks_units,
                'free' => $free,
                'total' => $total,
                'inUse' => $total ? round(($total - $free) / $total * 100) : 0,
                'stock' => match (true) {
                    ! $a->tracks_units => ['success', 'heroicon-o-check-circle', 'Always available'],
                    $free === 0 => ['danger', 'heroicon-o-exclamation-triangle', 'All out'],
                    $free / max(1, $total) < 0.3 => ['warning', 'heroicon-o-clock', 'Running low'],
                    default => ['success', 'heroicon-o-check-circle', 'Available'],
                },
                'price' => $a->price_cents === null ? null
                    : Money::format($a->price_cents).($a->pricing_model ? ' '.mb_strtolower($a->pricing_model->label()) : ''),
                'priceConfirmed' => $pricesApproved && $a->price_cents !== null,
                'editUrl' => $canEdit ? AddonResource::getUrl('edit', ['record' => $a]) : null,
            ];
        });

        // Rule 3 lives with the other extras in Figma: "Additional driver".
        $driverFee = $policy->value('drivers.additional_driver_fee');
        $driverPer = $policy->value('drivers.additional_driver_fee_per');
        $driverMax = $policy->value('drivers.max_additional_drivers');

        return [
            'cards' => $cards,
            'driver' => [
                'approved' => $policy->isRuleApproved(3),
                'status' => $policy->ruleStatus(3),
                'max' => $driverMax === null ? null : "Up to {$driverMax}",
                'price' => $driverFee === null ? null : Money::format($driverFee).($driverPer ? ' per '.($driverPer === 'day' ? 'day' : 'trip') : ''),
                'editUrl' => auth()->user()?->can(StaffPermission::EditBusinessRules->value) ? RuleSetup::getUrl(['rule' => 3]) : null,
            ],
            'pricing' => ['approved' => $pricesApproved, 'status' => $policy->ruleStatus(25)],
        ];
    }
}

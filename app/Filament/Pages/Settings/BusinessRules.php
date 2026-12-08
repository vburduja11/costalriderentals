<?php

namespace App\Filament\Pages\Settings;

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleDefinition;
use App\Domain\Settings\RuleGroup;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Mail\BusinessRulesList;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Mail;
use UnitEnum;

/** Figma "Settings — Business rules": the 27 rules by group with their labels. */
class BusinessRules extends Page
{
    protected string $view = 'filament.pages.settings.business-rules';

    protected static ?string $slug = 'settings';

    // Figma side menu: "Settings" under Finance & System, with sub-items.
    protected static ?string $navigationLabel = 'Settings';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 90;

    protected static ?string $title = 'Settings';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::EditBusinessRules->value);
    }

    public function getSubheading(): string
    {
        return 'Your business rules. Each one shows up in bookings, agreements and payments once it is set.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [static::getUrl() => 'Settings'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('businessDetails')
                ->label('Business details')
                ->icon(Heroicon::OutlinedPencil)
                ->color('gray')
                ->size(Size::Large)
                ->url(BusinessDetails::getUrl())
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary']),

            Action::make('sendListToOwner')
                ->label('Send list to owner')
                ->icon(Heroicon::OutlinedEnvelope)
                ->size(Size::Large)
                ->requiresConfirmation()
                ->modalHeading('Email the rule list to the owner?')
                ->modalDescription('The owner gets every rule with its current status, so they can decide the open ones.')
                ->modalSubmitActionLabel('Send')
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->action(fn () => $this->sendListToOwner()),

            Action::make('startSetup')
                ->label('Start setup')
                ->icon(Heroicon::OutlinedArrowRight)
                ->size(Size::Large)
                ->url(fn () => RuleSetup::getUrl(['rule' => $this->firstOpenRule()]))
                ->extraAttributes(['class' => 'crr-btn crr-btn--accent']),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);
        $rules = collect(PolicyCatalog::rules());

        $groups = collect(RuleGroup::ruleGroups())->mapWithKeys(fn (RuleGroup $group) => [$group->value => [
            'group' => $group,
            'set' => $policy->approvedRuleCount($group),
            'rules' => $rules->filter(fn (RuleDefinition $r) => $r->group === $group)->map(fn (RuleDefinition $r) => [
                'rule' => $r,
                'status' => $policy->ruleStatus($r->number),
                'decided' => $r->settings[0]->summarise($policy->value($r->settings[0]->key)),
                'url' => RuleSetup::getUrl(['rule' => $r->number]),
            ])->values()->all(),
        ]]);

        return [
            'approved' => $policy->approvedRuleCount(),
            'total' => $rules->count(),
            // Figma layout: Drivers + Booking on the left, Money + Trip + Messages on the right.
            'columns' => [
                [$groups['drivers'], $groups['booking']],
                [$groups['money'], $groups['trip'], $groups['messages']],
            ],
        ];
    }

    private function firstOpenRule(): int
    {
        $policy = app(Policy::class);

        foreach (PolicyCatalog::rules() as $number => $rule) {
            if (! $policy->isRuleApproved($number)) {
                return $number;
            }
        }

        return 1;
    }

    private function sendListToOwner(): void
    {
        $owners = User::role(StaffRole::Owner->value)->where('is_active', true)->get();

        if ($owners->isEmpty()) {
            Notification::make()->title('There is no active owner account to send to.')->warning()->send();

            return;
        }

        foreach ($owners as $owner) {
            Mail::to($owner->email)->queue(new BusinessRulesList);
        }

        Notification::make()->title('Rule list sent to the owner.')->success()->send();
    }
}

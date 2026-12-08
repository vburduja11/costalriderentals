<?php

namespace App\Filament\Pages\Settings;

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\UpdateRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingDefinition;
use App\Domain\Settings\SettingType;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Enums\StaffPermission;
use App\Filament\Forms\MoneyInput;
use App\Models\DeliveryZone;
use App\Models\DeliveryZoneZip;
use App\Models\Location;
use App\Models\User;
use App\Models\ZipCode;
use App\Support\Money;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Figma "Delivery & collection" (237:9449): places, zones, a ring map and delivery rules.
 * Every price is a placeholder until the owner approves Policy 26.
 *
 * @property-read Schema $form
 */
class DeliveryZones extends Page
{
    protected string $view = 'filament.pages.settings.delivery-zones';

    protected static ?string $slug = 'settings/delivery';

    protected static ?string $title = 'Delivery & collection';

    protected static ?string $navigationLabel = 'Delivery & collection';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static ?string $navigationParentItem = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 92;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ViewFleet->value);
    }

    public function getSubheading(): string
    {
        return 'Where we bring cars to customers and pick them up, and what it costs. All prices are placeholders until the owner confirms them.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [BusinessRules::getUrl() => 'Settings', '' => 'Delivery & collection'];
    }

    public function mount(): void
    {
        $policy = app(Policy::class);
        $state = [];
        foreach ($this->ruleSettings() as $d) {
            data_set($state, $d->key, $policy->value($d->key));
        }
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $readOnly = ! $this->canEditRules();
        $hint = fn (SettingDefinition $d) => $d->type === SettingType::Money ? 'Price to be confirmed' : 'To be confirmed';
        $fields = collect($this->ruleSettings())->map(fn (SettingDefinition $d) => (match ($d->type) {
            SettingType::Money => MoneyInput::make($d->key),
            SettingType::Text => TextInput::make($d->key)->maxLength(120)->placeholder('Not set'),
            default => TextInput::make($d->key)->integer()->minValue(0)->maxValue($d->max)->suffix($d->unit)->placeholder('Not set'),
        })->label($d->label)->helperText($hint($d))->disabled($readOnly));

        return $schema->statePath('data')->components([Grid::make(3)->schema($fields->all())]);
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label('Save changes')
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => $this->canEditRules())
            ->action(fn () => $this->save());
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $values = [];
        foreach ($this->ruleSettings() as $d) {
            $value = data_get($state, $d->key);
            $values[$d->key] = $value === '' ? null : $value;
        }

        try {
            app(UpdateRule::class)->run($this->user(), 26, $values);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        }

        Notification::make()->title('Delivery rules saved. The owner will be asked to approve them.')->success()->send();
    }

    public function approvePricesAction(): Action
    {
        return Action::make('approvePrices')
            ->label('Approve prices')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn () => $this->user()->can(StaffPermission::ApproveBusinessRules->value))
            ->requiresConfirmation()
            ->modalHeading('Approve delivery places, zones and rules?')
            ->modalDescription('Policy 26. The booking site starts charging these fees.')
            ->action(function () {
                try {
                    app(ApproveRule::class)->run($this->user(), 26);
                } catch (ValidationException $e) {
                    Notification::make()->title('Not ready to approve')->body(implode(' ', $e->validator->errors()->all()))->danger()->send();

                    return;
                }
                Notification::make()->title('Delivery prices approved.')->success()->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [$this->approvePricesAction(), $this->saveAction()];
    }

    public function createLocationAction(): Action
    {
        return Action::make('createLocation')
            ->label('Add place')
            ->icon(Heroicon::OutlinedPlus)
            ->link()
            ->visible(fn () => $this->canManage())
            ->modalHeading('Add a pickup / return place')
            ->schema($this->locationSchema())
            ->action(function (array $data) {
                Location::create($data);
                Notification::make()->title('Place added.')->success()->send();
            });
    }

    public function editLocationAction(): Action
    {
        return Action::make('editLocation')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencil)
            ->iconButton()
            ->visible(fn () => $this->canManage())
            ->modalHeading('Edit place')
            ->fillForm(fn (array $arguments) => $this->place($arguments['location'])->attributesToArray())
            ->schema($this->locationSchema())
            ->action(function (array $data, array $arguments) {
                $this->place($arguments['location'])->update($data);
                Notification::make()->title('Place saved.')->success()->send();
            });
    }

    public function createZoneAction(): Action
    {
        return Action::make('createZone')
            ->label('Add zone')
            ->icon(Heroicon::OutlinedPlus)
            ->link()
            ->visible(fn () => $this->canManage())
            ->modalHeading('Add a delivery zone')
            ->schema($this->zoneSchema(null))
            ->action(function (array $data) {
                $this->saveZone(new DeliveryZone, $data);
                Notification::make()->title('Zone added.')->success()->send();
            });
    }

    public function editZoneAction(): Action
    {
        return Action::make('editZone')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencil)
            ->iconButton()
            ->visible(fn () => $this->canManage())
            ->modalHeading('Edit zone')
            ->fillForm(function (array $arguments) {
                $zone = $this->zone($arguments['zone'])->load('zips');

                return [...$zone->attributesToArray(), 'zips' => $zone->zips->pluck('zip')->all()];
            })
            ->schema(fn (array $arguments) => $this->zoneSchema((int) $arguments['zone']))
            ->action(function (array $data, array $arguments) {
                $this->saveZone($this->zone($arguments['zone']), $data);
                Notification::make()->title('Zone saved.')->success()->send();
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $policy = app(Policy::class);
        $approved = $policy->isRuleApproved(26);
        $zones = DeliveryZone::with('zips')->orderBy('sort')->orderBy('min_miles')->get();

        return [
            'places' => Location::orderBy('sort')->orderBy('id')->get(),
            'zones' => $zones,
            'approved' => $approved,
            'status' => $policy->ruleStatus(26),
            'ring' => $this->ringMap($zones),
            'fee' => fn (?int $cents) => $cents === null ? null : Money::format($cents),
        ];
    }

    /** @return list<Component|Field> */
    private function locationSchema(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(80)->columnSpanFull(),
                Select::make('type')->options(LocationType::options())->required()->native(false),
                Select::make('fee_type')->label('How the fee works')->options(LocationFeeType::options())->required()->native(false)->live(),
                MoneyInput::make('delivery_fee_cents')->label('Delivery fee')->visible(fn (Get $get) => $get('fee_type') === LocationFeeType::Flat->value),
                MoneyInput::make('collection_fee_cents')->label('Collection fee')->visible(fn (Get $get) => $get('fee_type') === LocationFeeType::Flat->value),
                TextInput::make('address_line1')->label('Street address')->maxLength(120)->columnSpanFull(),
                TextInput::make('city')->maxLength(60),
                TextInput::make('zip')->label('ZIP')->validationAttribute('ZIP')->length(5)->exists(ZipCode::class, 'zip'),
                TextInput::make('latitude')->numeric()->minValue(24)->maxValue(31.1),
                TextInput::make('longitude')->numeric()->minValue(-87.7)->maxValue(-79.8),
                Textarea::make('instructions')->rows(2)->maxLength(300)->placeholder('Curbside at departures')->columnSpanFull(),
                Toggle::make('shown_online')->label('Shown online')->default(true),
                Toggle::make('is_active')->label('Active')->default(true),
                TextInput::make('sort')->integer()->minValue(0)->default(0),
            ]),
        ];
    }

    /** @return list<Component> */
    private function zoneSchema(?int $zoneId): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(40),
                TextInput::make('areas')->label('Areas (examples)')->maxLength(160),
                TextInput::make('min_miles')->label('From (miles)')->numeric()->required()->minValue(0)->maxValue(500),
                TextInput::make('max_miles')->label('Up to (miles)')->numeric()->minValue(0)->maxValue(500)
                    ->helperText('Leave empty for "and beyond".')
                    ->gt('min_miles'),
                Toggle::make('quote_only')->label('Quote by phone')->live()->columnSpanFull(),
                MoneyInput::make('delivery_fee_cents')->label('Delivery fee')->hidden(fn (Get $get) => (bool) $get('quote_only')),
                MoneyInput::make('collection_fee_cents')->label('Collection fee')->hidden(fn (Get $get) => (bool) $get('quote_only')),
                MoneyInput::make('after_hours_fee_cents')->label('After-hours fee')->hidden(fn (Get $get) => (bool) $get('quote_only')),
                TagsInput::make('zips')->label('Always in this zone (ZIP codes)')->placeholder('32548')
                    ->helperText('Optional. A ZIP here belongs to this zone whatever its distance.')
                    ->nestedRecursiveRules(['digits:5'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($zoneId) {
                        $zips = collect((array) $value)->map(fn ($z) => (string) $z);
                        $unknown = $zips->diff(ZipCode::whereIn('zip', $zips)->pluck('zip'));
                        if ($unknown->isNotEmpty()) {
                            $fail('Not a Florida ZIP code: '.$unknown->implode(', ').'.');
                        }
                        $taken = DeliveryZoneZip::with('zone')->whereIn('zip', $zips)
                            ->when($zoneId, fn ($q) => $q->where('delivery_zone_id', '!=', $zoneId))->get();
                        if ($taken->isNotEmpty()) {
                            $fail($taken->map(fn ($t) => "{$t->zip} is already in {$t->zone?->name}")->implode('; ').'.');
                        }
                    })
                    ->columnSpanFull(),
                Toggle::make('is_active')->label('Active')->default(true),
                TextInput::make('sort')->integer()->minValue(0)->default(0),
            ]),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function saveZone(DeliveryZone $zone, array $data): void
    {
        $raw = is_array($data['zips'] ?? null) ? $data['zips'] : [];
        $zips = collect(array_map(fn (mixed $z): string => is_scalar($z) ? (string) $z : '', $raw))->filter()->unique()->values();
        unset($data['zips']);

        DB::transaction(function () use ($zone, $data, $zips) {
            $zone->fill($data)->save();
            $zone->zips()->whereNotIn('zip', $zips)->get()->each->delete();
            foreach ($zips->diff($zone->zips()->pluck('zip')) as $zip) {
                $zone->zips()->create(['zip' => $zip]);
            }
        });
    }

    /**
     * Rings for the "Zone map": radius by each zone's outer distance.
     *
     * @param  Collection<int, DeliveryZone>  $zones
     * @return list<array{name: string, r: float}>
     */
    private function ringMap($zones): array
    {
        $bounded = $zones->where('is_active', true)->whereNotNull('max_miles')->sortByDesc('max_miles')->values();
        $outer = (float) $bounded->first()?->max_miles;
        if ($outer <= 0) {
            return [];
        }

        return array_values($bounded->map(fn (DeliveryZone $z) => ['name' => $z->name, 'r' => round(((float) $z->max_miles) / $outer * 120, 1)])->all());
    }

    /** @return list<SettingDefinition> */
    private function ruleSettings(): array
    {
        return array_values(array_filter(PolicyCatalog::rule(26)->settings, fn (SettingDefinition $d) => $d->type->isEditableHere()));
    }

    private function place(mixed $id): Location
    {
        return Location::query()->whereKey($id)->firstOrFail();
    }

    private function zone(mixed $id): DeliveryZone
    {
        return DeliveryZone::query()->whereKey($id)->firstOrFail();
    }

    private function canManage(): bool
    {
        return $this->user()->can(StaffPermission::ManageFleet->value);
    }

    private function canEditRules(): bool
    {
        return $this->user()->can(StaffPermission::EditBusinessRules->value);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}

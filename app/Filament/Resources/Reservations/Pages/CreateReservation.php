<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\PriceQuoter;
use App\Domain\Booking\Quote;
use App\Domain\Booking\QuoteRequest;
use App\Domain\Booking\TripWindow;
use App\Domain\Reservations\Actions\CreateStaffBooking;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Enums\ReservationSource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Addon;
use App\Models\Location;
use App\Models\User;
use App\Models\VehicleClass;
use App\Support\UsStates;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * "New reservation" for phone and walk-in renters (spec I4 CreateReservation): trip and car,
 * extras, renter and drivers, then a live price from the same PriceQuoter as the website.
 *
 * @property-read Schema $form
 */
class CreateReservation extends Page
{
    protected static string $resource = ReservationResource::class;

    protected string $view = 'filament.reservations.create';

    protected static ?string $title = 'New reservation';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function getSubheading(): string
    {
        return 'For a renter on the phone or at the counter. Same cars, prices and rules as the website; licenses are checked by hand.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [ReservationResource::getUrl() => 'Reservations', '' => 'New reservation'];
    }

    public function mount(): void
    {
        abort_unless(ReservationResource::canCreate(), 403);
        $start = now()->addDay()->setTime(10, 0);
        $this->form->fill([
            'source' => ReservationSource::Phone->value,
            'pickup_at' => $start->format('Y-m-d H:i'),
            'return_at' => $start->copy()->addDays(3)->format('Y-m-d H:i'),
            'pickup_location_id' => Location::where('type', LocationType::Office)->where('is_active', true)->value('id'),
            'email_renter' => true,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $places = fn () => Location::where('is_active', true)->whereNot('type', LocationType::QuoteOnly)->orderBy('sort')->pluck('name', 'id')->all();
        $needsAddress = fn (?string $id) => $id !== null && Location::find((int) $id)?->fee_type === LocationFeeType::Zone;

        return $schema->statePath('data')->components([
            Section::make('Trip')->icon(Heroicon::OutlinedCalendarDays)->columns(2)->schema([
                Radio::make('source')->label('Booked')->inline()->required()->columnSpanFull()
                    ->options([ReservationSource::Phone->value => 'By phone', ReservationSource::WalkIn->value => 'Walk-in']),
                Select::make('vehicle_class_id')->label('Car type')->required()->live()->native(false)->columnSpanFull()
                    ->options(fn () => VehicleClass::orderBy('sort')->get()->mapWithKeys(fn (VehicleClass $c) => [$c->id => $c->displayTitle()])->all()),
                DateTimePicker::make('pickup_at')->label('Pickup')->required()->live(onBlur: true)->seconds(false)->minutesStep(15),
                DateTimePicker::make('return_at')->label('Return')->required()->live(onBlur: true)->seconds(false)->minutesStep(15)->after('pickup_at'),
                Select::make('pickup_location_id')->label('Pickup place')->required()->live()->native(false)->options($places),
                Select::make('return_location_id')->label('Return place')->live()->native(false)->options($places)->placeholder('Same as pickup'),
                TextInput::make('pickup_address')->label('Delivery address')->maxLength(200)->required(fn (Get $get) => $needsAddress($get('pickup_location_id')))
                    ->visible(fn (Get $get) => $needsAddress($get('pickup_location_id'))),
                TextInput::make('pickup_zip')->label('ZIP')->validationAttribute('ZIP')->live(onBlur: true)->rule('regex:/^\d{5}$/')->validationMessages(['regex' => 'Enter a 5-digit ZIP code, like 32548.'])->required(fn (Get $get) => $needsAddress($get('pickup_location_id')))
                    ->visible(fn (Get $get) => $needsAddress($get('pickup_location_id'))),
                TextInput::make('return_address')->label('Collection address')->maxLength(200)->required(fn (Get $get) => $needsAddress($get('return_location_id')))
                    ->visible(fn (Get $get) => $needsAddress($get('return_location_id'))),
                TextInput::make('return_zip')->label('ZIP')->validationAttribute('ZIP')->live(onBlur: true)->rule('regex:/^\d{5}$/')->validationMessages(['regex' => 'Enter a 5-digit ZIP code, like 32548.'])->required(fn (Get $get) => $needsAddress($get('return_location_id')))
                    ->visible(fn (Get $get) => $needsAddress($get('return_location_id'))),
            ]),
            Section::make('Extras')->icon(Heroicon::OutlinedSparkles)->columns(3)->statePath('addons')->collapsible()
                ->schema(fn () => Addon::query()->active()->orderBy('sort')->get()->map(fn (Addon $a) => Select::make((string) $a->id)->label($a->name)->live()->native(false)
                    ->options(collect(range(0, max(1, $a->max_per_reservation)))->mapWithKeys(fn (int $n) => [(string) $n => (string) $n])->all())->default(0)->selectablePlaceholder(false))->all()),
            Section::make('Renter')->icon(Heroicon::OutlinedUser)->columns(2)->statePath('renter')->schema([
                TextInput::make('full_name')->label('Full name (as on the license)')->required()->maxLength(160)->columnSpanFull(),
                TextInput::make('email')->label('Email')->email()->required()->maxLength(190),
                TextInput::make('phone')->label('Mobile')->tel()->required()->maxLength(30),
                DatePicker::make('dob')->label('Date of birth')->required()->live(onBlur: true)->before('today'),
                TextInput::make('address_line1')->label('Home address')->required()->maxLength(160)->columnSpanFull(),
                TextInput::make('city')->label('City')->required()->maxLength(80),
                Grid::make(2)->schema([
                    TextInput::make('region')->label('State')->required()->maxLength(40)->default('FL'),
                    TextInput::make('zip')->label('ZIP')->validationAttribute('ZIP')->required()->maxLength(10),
                ]),
                Select::make('license_region')->label('License issuing state')->required()->searchable()->options(UsStates::options())->in(UsStates::values())->default('Florida'),
                DatePicker::make('license_expires')->label('License expires')->required()->after('today'),
                TextInput::make('insurance_company')->label('Insurance provider')->placeholder('e.g. Geico')->required()->maxLength(80),
                TextInput::make('insurance_policy')->label('Policy number')->required()->maxLength(40),
                DatePicker::make('insurance_expires')->label('Policy expires')->required()->after('today'),
            ]),
            Section::make('Extra drivers')->icon(Heroicon::OutlinedUsers)->collapsible()->collapsed()->schema([
                Repeater::make('drivers')->hiddenLabel()->live()->defaultItems(0)->addActionLabel('Add a driver')->columns(2)->maxItems(5)->schema([
                    TextInput::make('full_name')->label('Full name')->required()->maxLength(160),
                    DatePicker::make('dob')->label('Date of birth')->required()->before('today'),
                    Select::make('license_region')->label('License issuing state')->required()->searchable()->options(UsStates::options())->in(UsStates::values())->default('Florida'),
                    DatePicker::make('license_expires')->label('License expires')->required()->after('today'),
                ]),
            ]),
            Section::make('Notes')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->schema([
                Grid::make(1)->schema([
                    Textarea::make('notes')->label('For the office (the renter does not see this)')->rows(2)->maxLength(1000),
                    Toggle::make('email_renter')->label('Email the renter the confirmation with a link to pay'),
                ]),
            ]),
        ]);
    }

    /** Live price for the side panel; null until the trip is filled in. */
    public function quote(): ?Quote
    {
        $d = $this->data ?? [];
        $class = isset($d['vehicle_class_id']) ? VehicleClass::find((int) $d['vehicle_class_id']) : null;
        if ($class === null || empty($d['pickup_at']) || empty($d['return_at'])) {
            return null;
        }
        try {
            $window = TripWindow::fromLocal((string) $d['pickup_at'], (string) $d['return_at']);
            $pickup = isset($d['pickup_location_id']) ? Location::find((int) $d['pickup_location_id']) : null;
            $return = isset($d['return_location_id']) ? Location::find((int) $d['return_location_id']) : null;
            $dob = $d['renter']['dob'] ?? null;
            $ages = array_filter(array_map(fn ($x) => $x ? CarbonImmutable::parse($x)->diffInYears($window->pickupAt) : null, [$dob, ...array_column($d['drivers'] ?? [], 'dob')]));

            return app(PriceQuoter::class)->quote(new QuoteRequest(
                vehicleClass: $class, window: $window, pickupPlace: $pickup, returnPlace: $return ?? $pickup,
                pickupZip: $d['pickup_zip'] ?? null, returnZip: $return === null ? ($d['pickup_zip'] ?? null) : ($d['return_zip'] ?? null),
                addons: array_filter(array_map('intval', $d['addons'] ?? [])),
                additionalDrivers: count($d['drivers'] ?? []),
                youngestDriverAge: $ages === [] ? null : (int) min($ages),
            ));
        } catch (InvalidArgumentException) {
            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function freeCars(): ?int
    {
        $d = $this->data ?? [];
        $class = isset($d['vehicle_class_id']) ? VehicleClass::find((int) $d['vehicle_class_id']) : null;
        try {
            return $class && ! empty($d['pickup_at']) && ! empty($d['return_at'])
                ? app(AvailabilityService::class)->freeCars($class, TripWindow::fromLocal((string) $d['pickup_at'], (string) $d['return_at'])) : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function bookAction(): Action
    {
        return Action::make('book')->label('Book it')->icon(Heroicon::OutlinedCheck)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary', 'data-test' => 'book'])
            ->action(fn (Action $action) => $this->book($action));
    }

    public function book(?Action $action = null): mixed
    {
        $d = $this->form->getState();
        $user = auth()->user();
        assert($user instanceof User);
        try {
            $reservation = app(CreateStaffBooking::class)->run([
                'vehicle_class_id' => (int) $d['vehicle_class_id'], 'pickup_at' => (string) $d['pickup_at'], 'return_at' => (string) $d['return_at'],
                'pickup_location_id' => $d['pickup_location_id'] ?? null, 'return_location_id' => $d['return_location_id'] ?? null,
                'pickup_address' => $d['pickup_address'] ?? null, 'pickup_zip' => $d['pickup_zip'] ?? null,
                'return_address' => $d['return_address'] ?? null, 'return_zip' => $d['return_zip'] ?? null,
                'addons' => array_map('intval', $d['addons'] ?? []),
                'renter' => $d['renter'], 'drivers' => array_values($d['drivers'] ?? []),
                'source' => (string) $d['source'], 'notes' => $d['notes'] ?? null, 'email_renter' => (bool) ($d['email_renter'] ?? true),
            ], $user);
        } catch (ValidationException|AuthorizationException $e) {
            Notification::make()->danger()->title($e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage())->send();
            $action?->halt();

            return null;
        }
        Notification::make()->success()->title("Booked #{$reservation->number}")
            ->body(($d['email_renter'] ?? true) ? 'The renter has the confirmation with a link to pay.' : null)->send();

        return redirect(ReservationResource::getUrl('view', ['record' => $reservation]));
    }
}

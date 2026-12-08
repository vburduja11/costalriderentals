<?php

namespace App\Filament\Resources\Reservations;

use App\Domain\Reservations\ReservationRow;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\Pages\ListReservations;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\Reservation;
use App\Models\VehicleClass;
use BackedEnum;
use Filament\Actions\Action;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

/** Figma "03 — Reservations & Calendar" (162:4095) and "04 — Reservation Workspace" (176:9614). */
class ReservationResource extends Resource
{
    protected static ?string $model = Reservation::class;

    protected static ?string $slug = 'reservations';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Reservations';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageBookings->value);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** @return Builder<Reservation> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Reservation> $query */
        $query = parent::getEloquentQuery();

        return $query->with(['customer', 'vehicleClass', 'vehicle.photos', 'drivers', 'refunds']);
    }

    /** Sidebar: "Reservations" with the Figma sub-pages under it. */
    public static function getNavigationItems(): array
    {
        $url = fn (string $tab) => static::getUrl('index', ['tab' => $tab]);
        $onList = fn (string $tab) => fn (): bool => request()->routeIs(static::getRouteBaseName().'.index') && request()->query('tab', 'all') === $tab;
        $count = fn (callable $scope) => ($n = $scope(Reservation::query())->count()) > 0 ? (string) $n : null;
        $parent = 'Reservations';

        return [
            ...parent::getNavigationItems(),
            NavigationItem::make('All reservations')->parentItem($parent)->group(static::getNavigationGroup())->url($url('all'))->isActiveWhen($onList('all'))->sort(1),
            NavigationItem::make("Today's pickups")->parentItem($parent)->group(static::getNavigationGroup())->url($url('pickups'))->isActiveWhen($onList('pickups'))->sort(3)
                ->badge(fn () => $count(fn (Builder $q) => ReservationRow::pickups($q))),
            NavigationItem::make("Today's returns")->parentItem($parent)->group(static::getNavigationGroup())->url($url('returns'))->isActiveWhen($onList('returns'))->sort(4)
                ->badge(fn () => $count(fn (Builder $q) => ReservationRow::returns($q))),
            NavigationItem::make('Active rentals')->parentItem($parent)->group(static::getNavigationGroup())->url($url('out'))->isActiveWhen($onList('out'))->sort(5)
                ->badge(fn () => $count(fn (Builder $q) => ReservationRow::onRental($q))),
            NavigationItem::make('Cancellations')->parentItem($parent)->group(static::getNavigationGroup())->url($url('cancelled'))->isActiveWhen($onList('cancelled'))->sort(7),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ReservationRow::today(Reservation::query())->count();

        return $n > 0 ? (string) $n : null;
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'customer.first_name', 'customer.last_name', 'customer.email', 'customer.phone', 'vehicle.unit_number', 'vehicle.plate',
            'payments.stripe_payment_intent_id', 'payments.stripe_charge_id'];
    }

    /**
     * Staff often type the number as printed, "#CRR-10458".
     *
     * @return Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): Collection
    {
        return parent::getGlobalSearchResults(ltrim(trim($search), '#'));
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Reservation $record */
        return '#'.$record->number.' · '.($record->customer?->fullName() ?? 'No renter');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Reservation $record */
        return [
            'Car' => $record->vehicle?->title() ?? $record->vehicleClass->name,
            'Dates' => $record->pickup_at->format('M j').' → '.$record->return_at->format('M j'),
            'Status' => $record->status->label(),
        ];
    }

    /** @return Builder<Reservation> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        /** @var Builder<Reservation> $query */
        $query = parent::getGlobalSearchEloquentQuery();

        return $query->with(['customer', 'vehicle', 'vehicleClass']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('pickup_at', 'desc')
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                ->where('number', 'like', '%'.ltrim(trim($search), '#').'%')
                ->orWhereHas('customer', fn (Builder $c) => $c->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))))
            ->searchPlaceholder('Name, phone or #CR number')
            ->recordUrl(fn (Reservation $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                ViewColumn::make('number')->label('Reservation')->view('filament.reservations.columns.number')->sortable(),
                ViewColumn::make('customer')->label('Customer')->view('filament.reservations.columns.customer'),
                ViewColumn::make('vehicle')->label('Vehicle')->view('filament.reservations.columns.vehicle'),
                ViewColumn::make('pickup_at')->label('Dates')->view('filament.reservations.columns.dates')->sortable(),
                ViewColumn::make('status')->label('Status')->view('filament.reservations.columns.status'),
                ViewColumn::make('total_cents')->label('Paid')->view('filament.reservations.columns.money'),
            ])
            ->filters([
                SelectFilter::make('vehicle_class_id')->label('Car type')->options(fn () => VehicleClass::orderBy('sort')->pluck('name', 'id')->all()),
                SelectFilter::make('status')->options(collect(ReservationStatus::cases())->mapWithKeys(fn (ReservationStatus $s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('source')->label('Booked')->options([ReservationSource::Web->value => 'Online', ReservationSource::Phone->value => 'By phone', ReservationSource::WalkIn->value => 'Walk-in']),
            ])
            ->recordActions([
                Action::make('open')->label('Open')->icon(Heroicon::OutlinedEye)->button()
                    ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                    ->url(fn (Reservation $record) => static::getUrl('view', ['record' => $record])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReservations::route('/'),
            'create' => CreateReservation::route('/new'),
            'view' => ViewReservation::route('/{record}'),
        ];
    }
}

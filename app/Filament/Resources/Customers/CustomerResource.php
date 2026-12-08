<?php

namespace App\Filament\Resources\Customers;

use App\Domain\Drivers\DriverQueue;
use App\Enums\StaffPermission;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Customer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Figma "Customers — List" (172:7594) and "Customers — Driver approval" (172:8064). */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'email';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'email', 'phone'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Customer $record */
        return $record->fullName().' · '.$record->email;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(StaffPermission::ManageBookings->value) || $user?->can(StaffPermission::ApproveDrivers->value));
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
        return false; // Customers are created by bookings (phone bookings arrive in phase 11).
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Customer::query()->tap(fn (Builder $q) => DriverQueue::scopeCustomers($q))->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Drivers waiting for approval';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->searchable(['first_name', 'last_name', 'email', 'phone'])
            ->searchPlaceholder('Name, phone or email')
            ->recordUrl(fn (Customer $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                ViewColumn::make('customer')->label('Customer')->view('filament.customers.columns.who'),
                ViewColumn::make('contact')->label('Contact')->view('filament.customers.columns.contact'),
                TextColumn::make('reservations_count')->label('Rentals')->numeric(),
                ViewColumn::make('driver_check')->label('Driver check')->view('filament.customers.columns.driver-check'),
                ViewColumn::make('next_trip')->label('Next trip')->view('filament.customers.columns.next-trip'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(fn (Customer $r) => self::needsApproval($r) ? 'Review' : 'Open')
                    ->icon(Heroicon::OutlinedEye)
                    ->button()
                    ->color(fn (Customer $r) => self::needsApproval($r) ? 'primary' : 'gray')
                    ->extraAttributes(fn (Customer $r) => ['class' => 'crr-btn '.(self::needsApproval($r) ? 'crr-btn--primary' : 'crr-btn--secondary')])
                    ->url(fn (Customer $r) => static::getUrl('view', ['record' => $r])),
            ]);
    }

    /** @return Builder<Customer> */
    public static function getEloquentQuery(): Builder
    {
        return Customer::query()
            ->withCount(['reservations' => fn (Builder $r) => $r->whereNotIn('status', ['cancelled', 'pending_payment'])])
            ->with(['reservations' => fn ($r) => $r->whereIn('status', ['confirmed', 'checked_out'])->with(['vehicleClass', 'drivers'])->orderBy('pickup_at')]);
    }

    public static function needsApproval(Customer $customer): bool
    {
        return $customer->reservations->contains(fn ($r) => $r->drivers->contains(fn ($d) => in_array($d->approval_status, DriverQueue::OPEN, true)));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}

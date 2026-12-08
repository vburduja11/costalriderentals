<?php

namespace App\Filament\Resources\Agreements;

use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Domain\Settings\Policy;
use App\Enums\AgreementStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Agreements\Pages\AgreementContract;
use App\Filament\Resources\Agreements\Pages\FullContract;
use App\Filament\Resources\Agreements\Pages\ListAgreements;
use App\Filament\Resources\Agreements\Pages\SignOnIpad;
use App\Filament\Resources\Agreements\Pages\ViewAgreement;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Http\Controllers\Admin\DocumentController;
use App\Models\Agreement;
use App\Models\Reservation;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Figma "09 — Rental Agreements": list (170:6582), detail (170:7047), contract (210:10999), every field (184:10184). */
class AgreementResource extends Resource
{
    protected static ?string $model = Agreement::class;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Agreements';

    protected static ?string $modelLabel = 'agreement';

    protected static ?int $navigationSort = 5;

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
        return false; // Made from bookings (PrepareAgreement).
    }

    public static function table(Table $table): Table
    {
        return $table
            // Waiting ones first, soonest pickup first.
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw("status = 'ready_to_sign' desc")->orderBy(
                Reservation::select('pickup_at')->whereColumn('reservations.id', 'agreements.reservation_id')
            ))
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('reservation', fn (Builder $r) => $r->where('number', 'like', '%'.ltrim($search, '#').'%')
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")))))
            ->searchPlaceholder('Renter or #CRR number')
            ->recordUrl(fn (Agreement $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                ViewColumn::make('renter')->label('Renter')->view('filament.agreements.columns.renter'),
                ViewColumn::make('reservation')->label('Reservation')->view('filament.agreements.columns.reservation'),
                ViewColumn::make('sent')->label('Sent')->view('filament.agreements.columns.sent'),
                ViewColumn::make('how')->label('How')->view('filament.agreements.columns.how'),
                ViewColumn::make('stage')->label('Status')->view('filament.agreements.columns.stage'),
            ])
            ->recordActions([
                Action::make('booking')->label('Booking')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->link()
                    ->url(fn (Agreement $r) => ReservationResource::getUrl('view', ['record' => $r->reservation_id])),
                Action::make('sign')
                    ->label('Sign on iPad')->icon(Heroicon::OutlinedDeviceTablet)->button()
                    ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                    ->visible(fn (Agreement $r) => $r->isOpen() && ($r->opened_at !== null || ! self::onlineAllowed()))
                    ->url(fn (Agreement $r) => static::getUrl('sign', ['record' => $r])),
                self::sendAction('send', 'Send now')
                    ->visible(fn (Agreement $r) => $r->isOpen() && $r->sent_at === null && self::onlineAllowed())
                    ->extraAttributes(['class' => 'crr-btn crr-btn--accent']),
                self::sendAction('resend', 'Resend')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (Agreement $r) => $r->isOpen() && $r->sent_at !== null && $r->opened_at === null && self::onlineAllowed())
                    ->extraAttributes(['class' => 'crr-btn crr-btn--secondary']),
                Action::make('pdf')
                    ->label('View PDF')->icon(Heroicon::OutlinedEye)->button()
                    ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                    ->visible(fn (Agreement $r) => $r->document_id !== null)
                    ->url(fn (Agreement $r) => $r->document ? DocumentController::url($r->document) : null, shouldOpenInNewTab: true),
            ]);
    }

    public static function sendAction(string $name, string $label): Action
    {
        return Action::make($name)
            ->label($label)->icon(Heroicon::OutlinedPaperAirplane)->button()
            ->requiresConfirmation()
            ->modalHeading('Email the renter a link to sign?')
            ->modalDescription(fn (Agreement $r) => 'We email '.($r->reservation->customer->email ?? 'the renter').' a secure link. It works until the day after pickup.')
            ->modalSubmitActionLabel('Send link')
            ->action(function (Agreement $record) {
                /** @var User $user */
                $user = auth()->user();
                try {
                    app(SendAgreementForSignature::class)->run($record, $user);
                    Notification::make()->success()->title('Link sent to '.$record->reservation->customer?->email)->send();
                } catch (\LogicException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            });
    }

    public static function onlineAllowed(): bool
    {
        return SendAgreementForSignature::onlineSigningAllowed(app(Policy::class));
    }

    /** @return Builder<Agreement> */
    public static function getEloquentQuery(): Builder
    {
        return Agreement::query()
            ->where('status', '!=', AgreementStatus::Voided)
            ->with(['reservation.customer', 'reservation.vehicle', 'reservation.vehicleClass', 'document']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAgreements::route('/'),
            'view' => ViewAgreement::route('/{record}'),
            'contract' => AgreementContract::route('/{record}/contract'),
            'full' => FullContract::route('/{record}/every-field'),
            'sign' => SignOnIpad::route('/{record}/sign'),
        ];
    }
}

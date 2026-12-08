<?php

namespace App\Filament\Resources\Payments;

use App\Domain\Deposits\Actions\SettleDeposit;
use App\Domain\Deposits\DepositRules;
use App\Domain\Payments\PaymentRow;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Refunds\Actions\SendRefund;
use App\Enums\DepositStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\StaffPermission;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Figma "08 — Payments & Deposits" (173:8561): money taken, deposits on hold and refunds to send. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Payments & Deposits';

    protected static ?string $modelLabel = 'payment';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::TakePayments->value);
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
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = PaymentRow::needsAction(PaymentRow::listed(Payment::query()))->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('payments.id', 'desc')
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                ->where('payments.card_last4', ltrim($search, '• '))
                ->orWhere('payments.receipt_number', 'like', "%{$search}%")
                ->orWhereHas('reservation', fn (Builder $r) => $r->where('number', 'like', '%'.ltrim($search, '#').'%')
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")))))
            ->searchPlaceholder('Renter, #CRR or last 4')
            ->columns([
                ViewColumn::make('renter')->label('Renter')->view('filament.payments.columns.renter'),
                ViewColumn::make('what')->label('What')->view('filament.payments.columns.what'),
                ViewColumn::make('amount')->label('Amount')->view('filament.payments.columns.amount'),
                ViewColumn::make('card')->label('Card')->view('filament.payments.columns.card'),
                ViewColumn::make('state')->label('Status')->view('filament.payments.columns.status'),
            ])
            ->recordActions([
                self::sendRefundAction(),
                self::depositAction(),
                self::refundAction(),
            ]);
    }

    public static function sendRefundAction(): Action
    {
        return Action::make('sendRefund')
            ->label('Send refund')->icon(Heroicon::OutlinedArrowUturnLeft)->button()
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn (Payment $record) => self::canManage() && (new PaymentRow($record))->action() === PaymentRow::REFUND_DUE)
            ->requiresConfirmation()
            ->modalHeading(fn (Payment $record) => 'Send '.Money::format((new PaymentRow($record))->pendingRefundCents()).' back?')
            ->modalDescription(fn (Payment $record) => 'Stripe sends it to '.($record->cardLabel() ?? 'the card').'. Banks usually show it in 5–10 days.')
            ->modalSubmitActionLabel('Send refund')
            ->action(function (Payment $record, Action $action) {
                $sent = 0;
                foreach ($record->refunds()->where('status', RefundStatus::Pending)->get() as $refund) {
                    try {
                        $sent += app(SendRefund::class)->run($refund, self::user())->amount_cents;
                    } catch (ValidationException $e) {
                        self::fail($e, $action);
                    }
                }
                Notification::make()->success()->title('Refund sent · '.Money::format($sent))->send();
            });
    }

    public static function depositAction(): Action
    {
        return Action::make('deposit')
            ->label(fn (Payment $record) => (new PaymentRow($record))->action() === PaymentRow::DECIDE ? 'Review' : 'Keep or release')
            ->icon(Heroicon::OutlinedEye)->button()
            ->extraAttributes(fn (Payment $record) => ['class' => (new PaymentRow($record))->action() === PaymentRow::DECIDE ? 'crr-btn crr-btn--accent' : 'crr-btn crr-btn--secondary'])
            ->visible(fn (Payment $record) => self::canManage() && $record->purpose === PaymentPurpose::DepositHold && $record->deposit?->status === DepositStatus::Held)
            ->modalHeading('Security deposit')
            ->modalDescription(function (Payment $record) {
                $owed = $record->reservation->balance_cents;

                return Money::format($record->amount_cents).' is on hold on '.($record->cardLabel() ?? 'the card').'. '
                    .($owed > 0 ? 'The renter owes '.Money::format($owed).' on the bill.' : 'Nothing is owed on the bill.')
                    .(app(DepositRules::class)->releaseAfterHours() === null ? ' Release timing (rule 11) needs client approval, so staff decide.' : '');
            })
            ->fillForm(fn (Payment $record) => [
                'decision' => $record->reservation->balance_cents > 0 ? 'keep' : 'release',
                'amount' => min($record->deposit?->capturableCents() ?? 0, max(0, $record->reservation->balance_cents)),
            ])
            ->schema([
                Radio::make('decision')->label('Decision')->required()->live()
                    ->options(['release' => 'Release it all', 'keep' => 'Keep part or all for what is owed']),
                MoneyInput::make('amount')->label('Keep')->required()->visible(fn (Get $get) => $get('decision') === 'keep'),
                TextInput::make('note')->label('Note')->maxLength(250)->placeholder('Fuel and late return'),
            ])
            ->modalSubmitActionLabel('Save decision')
            ->action(function (Payment $record, array $data, Action $action) {
                $deposit = $record->deposit ?? abort(404);
                try {
                    if ($data['decision'] === 'keep') {
                        $kept = app(SettleDeposit::class)->keep($deposit, (int) $data['amount'], self::user(), $data['note'] ?: null);
                        Notification::make()->success()->title('Kept '.Money::format($kept).', the rest goes back to the card')->send();
                    } else {
                        app(SettleDeposit::class)->release($deposit, self::user(), $data['note'] ?: null);
                        Notification::make()->success()->title('Deposit released')->send();
                    }
                } catch (ValidationException $e) {
                    self::fail($e, $action);
                }
            });
    }

    public static function refundAction(): Action
    {
        return Action::make('refund')
            ->label('Refund')->icon(Heroicon::OutlinedArrowUturnLeft)->button()
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn (Payment $record) => self::canManage() && $record->status === PaymentStatus::Succeeded
                && (new PaymentRow($record))->action() === null && $record->refundableCents() > 0)
            ->modalHeading('Refund to the card')
            ->modalDescription(fn (Payment $record) => 'Up to '.Money::format($record->refundableCents()).' can go back to '.($record->cardLabel() ?? 'the card').'.')
            ->fillForm(fn (Payment $record) => ['amount' => $record->refundableCents()])
            ->schema([
                MoneyInput::make('amount')->label('Amount')->required(),
                Select::make('reason')->label('Why')->required()->options(RefundReason::options()),
                TextInput::make('note')->label('Note')->maxLength(250),
            ])
            ->modalSubmitActionLabel('Send refund')
            ->action(function (Payment $record, array $data, Action $action) {
                try {
                    $refunds = app(RequestRefund::class)->run($record->reservation, (int) $data['amount'], RefundReason::from($data['reason']), $data['note'] ?: null, self::user());
                    foreach ($refunds as $pending) {
                        app(SendRefund::class)->run($pending, self::user());
                    }
                } catch (ValidationException $e) {
                    self::fail($e, $action);
                }
                Notification::make()->success()->title('Refund sent · '.Money::format((int) $data['amount']))->send();
            });
    }

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageDepositsAndRefunds->value);
    }

    private static function fail(ValidationException $e, Action $action): never
    {
        Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?? $e->getMessage())->send();
        $action->halt();

        throw $e; // halt() throws; this line is never reached.
    }

    private static function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    /** @return Builder<Payment> */
    public static function getEloquentQuery(): Builder
    {
        return PaymentRow::listed(Payment::query()->with(['reservation.customer', 'reservation.vehicle', 'reservation.vehicleClass', 'reservation.inspections.damages', 'deposit', 'refunds']));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }
}

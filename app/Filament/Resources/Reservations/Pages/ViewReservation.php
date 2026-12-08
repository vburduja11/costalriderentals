<?php

namespace App\Filament\Resources\Reservations\Pages;

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Domain\Booking\LineKind;
use App\Domain\Customers\Actions\UpdateRenterInsurance;
use App\Domain\Customers\RenterInsurance;
use App\Domain\Delivery\Actions\UpdateDeliveryJob;
use App\Domain\Documents\DocumentRebuilder;
use App\Domain\Documents\DocumentStore;
use App\Domain\Documents\MoneyDocuments;
use App\Domain\Inspections\Actions\ConfirmCardNames;
use App\Domain\Inspections\Actions\OverridePickupBalance;
use App\Domain\Inspections\Actions\RecordMissedPickup;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Manage\Actions\CancelBooking;
use App\Domain\Manage\Actions\ChangeBooking;
use App\Domain\Manage\BookingAccess;
use App\Domain\Payments\Actions\RecordCashPayment;
use App\Domain\Payments\Actions\StartDepositCard;
use App\Domain\Payments\CashPayments;
use App\Domain\Refunds\RefundPolicy;
use App\Domain\Reservations\Actions\AddCharge;
use App\Domain\Reservations\Actions\AssignVehicle;
use App\Domain\Reservations\Actions\MarkNoShow;
use App\Domain\Reservations\ReservationProgress;
use App\Domain\Reservations\ReservationRow;
use App\Enums\BookingChangeType;
use App\Enums\DeliveryJobStatus;
use App\Enums\DocumentType;
use App\Enums\InspectionType;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Http\Controllers\Admin\DocumentController;
use App\Mail\BookingConfirmed;
use App\Mail\DocumentCopy;
use App\Mail\PayLink;
use App\Models\DeliveryJob;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Figma "Reservation Workspace" (176:9614): progress strip, one "next step", and cards for the
 * renter, the car and trip, and the money. Every action calls an app/Domain action.
 *
 * @property Reservation $record
 */
class ViewReservation extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ReservationResource::class;

    protected string $view = 'filament.reservations.workspace';

    public function mount(int|string $record): void
    {
        $reservation = $this->resolveRecord($record);
        assert($reservation instanceof Reservation);
        $this->record = $reservation;
        abort_unless(ReservationResource::canView($reservation), 403);
    }

    public function reservation(): Reservation
    {
        return $this->record->refresh()->load(['customer.reservations', 'vehicleClass', 'vehicle', 'drivers', 'agreements', 'inspections', 'deposits',
            'refunds', 'payments', 'lines', 'addons.addon', 'deliveryJobs.assignee', 'deliveryJobs.zone', 'pickupPlace', 'returnPlace', 'creator']);
    }

    public function getTitle(): string
    {
        return $this->record->customer?->fullName() ?? '#'.$this->record->number;
    }

    public function getSubheading(): string
    {
        $r = $this->record;

        return ($r->vehicle?->title() ?? $r->vehicleClass->name).' · '.$r->pickup_at->format('D, M j g:i A').' → '.$r->return_at->format('D, M j g:i A')
            .' · '.trans_choice(':count day|:count days', $r->billable_days)
            .' · '.($r->balance_cents > 0 ? Money::format($r->balance_cents).' due' : ($r->paid_cents > 0 ? 'Paid in full' : 'Nothing paid yet'));
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [ReservationResource::getUrl() => 'Reservations', '' => '#'.$this->record->number];
    }

    /** @return array{label: string, tone: string, icon: string} */
    public function badge(): array
    {
        return (new ReservationRow($this->record->loadMissing('drivers')))->status();
    }

    protected function getHeaderActions(): array
    {
        $c = $this->record->customer;

        return [
            Action::make('call')->label('Call')->icon(Heroicon::OutlinedPhone)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->visible($c?->phone !== null)->url('tel:'.preg_replace('/[^\d+]/', '', (string) $c?->phone)),
            Action::make('message')->label('Message')->icon(Heroicon::OutlinedPaperAirplane)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->visible($c !== null)->url('mailto:'.$c?->email.'?subject='.rawurlencode('Your booking '.$this->record->number)),
            // The quick actions staff reach for most; each shows only when this booking allows it.
            ActionGroup::make([
                $this->payHereAction(),
                $this->payLinkAction(),
                $this->shortcut('recordCash', 'recordCashShortcut', 'Record cash payment'),
                $this->shortcut('checkOut', 'startPickup', 'Start pickup'),
                $this->shortcut('checkIn', 'startReturn', 'Start return'),
                $this->refundAction(),
                $this->cancelAction(),
            ])->label('Take action')->icon(Heroicon::OutlinedBolt)->button()->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary']),
            ActionGroup::make([
                $this->changeDatesAction(),
                $this->assignAction()->label('Assign or change car'),
                $this->addChargeAction(),
                $this->depositCardAction(),
                $this->insuranceAction(),
                $this->resendConfirmationAction(),
                $this->noShowAction(),
            ])->label('Edit')->icon(Heroicon::OutlinedPencil)->button()->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary']),
        ];
    }

    /**
     * A "Take action" menu entry that opens one of the next-step actions. A separate action, so the
     * menu never restyles or renames the next-step button (Filament keeps one instance per name).
     */
    private function shortcut(string $target, string $name, string $label): Action
    {
        return Action::make($name)->label($label)
            ->icon(fn () => $this->getAction($target)?->getIcon())
            ->visible(fn (): bool => (bool) $this->getAction($target)?->isVisible())
            ->action(fn () => $this->replaceMountedAction($target));
    }

    private function staff(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }

    private function fail(ValidationException|AuthorizationException $e, Action $action): never
    {
        $message = $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage();
        Notification::make()->danger()->title($message)->send();
        $action->halt();
        throw $e;
    }

    private function confirmed(): bool
    {
        return $this->record->status === ReservationStatus::Confirmed;
    }

    // ── Next-step actions ────────────────────────────────────────────

    public function assignAction(): Action
    {
        return Action::make('assign')->label('Assign a car')->icon(Heroicon::OutlinedKey)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => in_array($this->record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true))
            ->modalHeading('Which car?')
            ->modalDescription(fn () => 'Only '.$this->record->vehicleClass->name.' cars free for the whole trip are listed.')
            ->schema([
                Select::make('vehicle')->label('Car')->required()->native(false)
                    ->default(fn () => $this->record->vehicle_id)
                    ->options(fn () => app(AssignVehicle::class)->freeCars($this->record)
                        ->mapWithKeys(fn (Vehicle $v) => [$v->id => "{$v->title()} · {$v->unit_number} · {$v->plate}"])->all()),
            ])
            ->modalSubmitActionLabel('Assign')
            ->action(function (array $data, Action $action) {
                try {
                    app(AssignVehicle::class)->run($this->record, Vehicle::findOrFail((int) $data['vehicle']), $this->staff());
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Car assigned: '.$this->record->refresh()->vehicle?->title())->send();
            });
    }

    /** Make (or open) the reservation confirmation PDF without emailing it. */
    public function confirmationPdfAction(): Action
    {
        return Action::make('confirmationPdf')
            ->label('Confirmation PDF')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->size('sm')
            ->visible(fn () => ! in_array($this->record->status, [ReservationStatus::PendingPayment], true))
            ->action(function () {
                $doc = app(MoneyDocuments::class)->ensure(DocumentType::Confirmation, $this->record, $this->staff()->id);
                $this->redirect(DocumentController::url($doc));
            });
    }

    public function payLinkAction(): Action
    {
        return Action::make('payLink')->label('Send pay link')->icon(Heroicon::OutlinedPaperAirplane)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => $this->record->balance_cents > 0 && $this->record->customer !== null
                && in_array($this->record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned], true))
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Email a link to pay '.Money::format($this->record->balance_cents).'?')
            ->modalDescription(fn () => 'Sent to '.$this->record->customer?->email.'. They pay by card on Manage My Booking; the booking updates when Stripe confirms.')
            ->modalSubmitActionLabel('Send link')
            ->action(function () {
                Mail::to((string) $this->record->customer?->email)->queue(new PayLink($this->record->id));
                activity()->performedOn($this->record)->causedBy($this->staff())->log('Pay link sent');
                Notification::make()->success()->title('Pay link sent to '.$this->record->customer?->email)->send();
            });
    }

    /** The renter pays on the counter iPad: the same secure Stripe page, opened in a new tab. */
    public function payHereAction(): Action
    {
        return Action::make('payHere')->label('Pay on this iPad')->icon(Heroicon::OutlinedDeviceTablet)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn () => $this->record->balance_cents > 0
                && in_array($this->record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned], true))
            ->url(fn () => app(BookingAccess::class)->link($this->record), shouldOpenInNewTab: true);
    }

    public function signAction(): Action
    {
        return Action::make('sign')->label('Sign on iPad')->icon(Heroicon::OutlinedDeviceTablet)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => $this->confirmed() && ! ReservationProgress::for($this->record)->agreementSigned())
            ->action(function (Action $action) {
                try {
                    $agreement = $this->record->currentAgreement() ?? app(PrepareAgreement::class)->run($this->record, $this->staff());
                } catch (ValidationException $e) {
                    $this->fail($e, $action);
                }

                return redirect(AgreementResource::getUrl('sign', ['record' => $agreement]));
            });
    }

    public function sendSignLinkAction(): Action
    {
        return Action::make('sendSignLink')->label(fn () => $this->record->currentAgreement()?->sent_at ? 'Resend link' : 'Email link to sign')
            ->icon(Heroicon::OutlinedPaperAirplane)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn () => $this->confirmed() && ! ReservationProgress::for($this->record)->agreementSigned() && AgreementResource::onlineAllowed())
            ->requiresConfirmation()
            ->modalHeading('Email the renter a link to sign?')
            ->modalSubmitActionLabel('Send link')
            ->action(function () {
                try {
                    $agreement = $this->record->currentAgreement() ?? app(PrepareAgreement::class)->run($this->record, $this->staff());
                    app(SendAgreementForSignature::class)->run($agreement, $this->staff());
                    Notification::make()->success()->title('Link sent to '.$this->record->customer?->email)->send();
                } catch (\LogicException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            });
    }

    public function checkOutAction(): Action
    {
        // Money owed: the modal says so and offers the ways to pay; there is no way through for staff.
        $block = fn () => $this->record->refresh()->pickupBalanceBlock();

        // Paid with more than one card: staff tick that every card is in the renter's or a listed driver's name.
        $cards = fn () => $block() === null && $this->record->cardNamesToCheck();

        return $this->inspectionAction('checkOut', 'Start check-out', InspectionType::Pickup, ReservationStatus::Confirmed)->icon(Heroicon::OutlinedKey)
            ->modalHidden(fn () => $block() === null && ! $cards())
            ->modalIcon(fn () => $block() !== null ? Heroicon::OutlinedBanknotes : Heroicon::OutlinedCreditCard)
            ->modalHeading(fn () => $block() !== null ? 'Balance '.Money::format($this->record->balance_cents).' due' : 'Check the cards before the keys go out')
            ->modalDescription(fn () => $block() ?? 'Paid with: '.implode(', ', $this->record->cardsUsed()).'. Compare the name on each card with the renter’s license or a listed driver’s.')
            ->schema(fn () => $cards() ? [Checkbox::make('cards_match')->label('Every card is in the renter’s or a listed driver’s name')->accepted()
                ->validationMessages(['accepted' => 'Check the names on the cards first.'])] : [])
            ->modalSubmitAction(fn () => $block() !== null ? false : null)
            ->modalSubmitActionLabel('Start check-out')
            ->modalCancelActionLabel(fn () => $block() !== null ? 'Close' : 'Cancel')
            ->extraModalFooterActions(fn () => $block() !== null ? [$this->payHereAction(), $this->payLinkAction(), $this->recordCashAction()] : []);
    }

    /** Rule 12: cash at the counter, when the owner turned it on. Up to the balance; receipt emailed. */
    public function recordCashAction(): Action
    {
        return Action::make('recordCash')->label('Record cash payment')->icon(Heroicon::OutlinedBanknotes)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn () => app(CashPayments::class)->enabled() && $this->record->balance_cents > 0
                && (bool) auth()->user()?->can(StaffPermission::TakePayments->value)
                && in_array($this->record->status, RecordCashPayment::STATUSES, true))
            ->modalHeading(fn () => 'Record cash · balance '.Money::format($this->record->balance_cents))
            ->modalDescription('Count the cash with the renter before saving. A receipt marked "Paid in cash" is made and emailed to the renter.')
            ->schema(fn () => [
                MoneyInput::make('amount')->label('Amount received')->required()->default(number_format($this->record->balance_cents / 100, 2, '.', '')),
                TextInput::make('received_by')->label('Received by')->default($this->staff()->name)->disabled()->dehydrated(false),
                TextInput::make('note')->label('Note (optional)')->maxLength(500)->placeholder('Two $50s, change given'),
            ])
            ->modalSubmitActionLabel('Save cash payment')
            ->action(function (array $data, Action $action) {
                try {
                    $payment = app(RecordCashPayment::class)->run($this->record, $this->staff(), (int) $data['amount'], $data['note'] ?? null);
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Cash '.Money::format($payment->captured_cents).' recorded')
                    ->body('Receipt '.$payment->receipt_number.'. Balance now '.Money::format($this->record->refresh()->balance_cents).'.')->send();
            });
    }

    /** The renter's own insurance (required): provider, policy number, expiration. */
    public function insuranceAction(): Action
    {
        return Action::make('insurance')->label(fn () => RenterInsurance::complete($this->record->customer) ? 'Renter’s insurance' : 'Add renter’s insurance')
            ->icon(Heroicon::OutlinedShieldCheck)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn () => $this->record->customer !== null && (bool) auth()->user()?->can(StaffPermission::ManageBookings->value)
                && in_array($this->record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true))
            ->modalHeading('Renter’s insurance')
            ->modalDescription('Copy it from the renter’s insurance card. It must be valid through the return date. It prints on the agreement.')
            ->fillForm(fn () => [
                'insurance_company' => $this->record->customer?->insurance_company,
                'insurance_policy' => $this->record->customer?->insurance_policy_number,
                'insurance_expires' => $this->record->customer?->insurance_expires?->toDateString(),
            ])
            ->schema([
                TextInput::make('insurance_company')->label('Insurance provider')->placeholder('e.g. Geico')->required()->maxLength(80),
                TextInput::make('insurance_policy')->label('Policy number')->required()->maxLength(40),
                DatePicker::make('insurance_expires')->label('Policy expires')->required(),
            ])
            ->modalSubmitActionLabel('Save insurance')
            ->action(function (array $data, Action $action) {
                try {
                    app(UpdateRenterInsurance::class)->run($this->record, $this->staff(), (string) $data['insurance_company'], (string) $data['insurance_policy'], (string) $data['insurance_expires']);
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Insurance saved')->send();
            });
    }

    /** At pickup: the renter puts the deposit hold on a different card, entered on the iPad. */
    public function depositCardAction(): Action
    {
        return Action::make('depositCard')->label('Use another card for the deposit')->icon(Heroicon::OutlinedCreditCard)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->visible(fn () => in_array($this->record->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)
                && (bool) auth()->user()?->can(StaffPermission::ManageBookings->value) && $this->record->customer !== null)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedCreditCard)
            ->modalHeading('Put the deposit on another card?')
            ->modalDescription('The card form opens on this iPad for the renter. Once Stripe holds the deposit on the new card, the hold on the booking card is released. The card must be in the renter’s or a listed driver’s name.')
            ->modalSubmitActionLabel('Open the card form')
            ->action(function (Action $action) {
                try {
                    app(StartDepositCard::class)->run($this->record, $this->staff());
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                $this->js('window.open('.json_encode(app(BookingAccess::class)->depositCardLink($this->record)).', "_blank")');
            });
    }

    /** Owner only: let the car go out with money owed. The reason goes on the booking and in the log. */
    public function overridePickupAction(): Action
    {
        return Action::make('overridePickup')->label('Start pickup anyway')->icon(Heroicon::OutlinedShieldExclamation)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
            ->color('warning')
            ->visible(fn () => $this->staff()->hasRole(StaffRole::Owner->value)
                && $this->record->status === ReservationStatus::Confirmed && $this->record->pickupBalanceBlock() !== null)
            ->modalHeading(fn () => 'Start the pickup with '.Money::format($this->record->balance_cents).' owed?')
            ->modalDescription('Only the owner can do this. Your name, the time, the amount owed and the reason are saved on the booking.')
            ->schema([Textarea::make('reason')->label('Reason')->required()->minLength(3)->maxLength(500)->rows(3)])
            ->modalSubmitActionLabel('Start pickup anyway')
            ->action(function (array $data, Action $action) {
                try {
                    app(OverridePickupBalance::class)->run($this->record, $this->staff(), (string) $data['reason']);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
                if ($this->record->vehicle_id === null) {
                    Notification::make()->warning()->title('Override saved. Assign a car to start the pickup.')->send();

                    return null;
                }

                return redirect(InspectionResource::getUrl('run', ['record' => app(ScheduleInspection::class)->run($this->record->refresh(), InspectionType::Pickup)]));
            });
    }

    /** A car that went out without the iPad pickup: type the mileage and fuel it left with, then check it in. */
    public function missedPickupAction(): Action
    {
        return Action::make('missedPickup')->label('Add pickup mileage and fuel')->icon(Heroicon::OutlinedClipboardDocumentList)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => $this->needsPickupReading() && (bool) auth()->user()?->can(StaffPermission::ManageBookings->value))
            ->modalHeading('Mileage and fuel when the car went out')
            ->modalDescription('No pickup inspection was done on the iPad. Copy them from the paper form, or use the last known reading. They are used for extra miles and refuel at return.')
            ->fillForm(fn () => ['odometer' => $this->record->vehicle?->odometer, 'fuel' => 8])
            ->schema([
                TextInput::make('odometer')->label('Odometer at pickup (miles)')->integer()->minValue(0)->required(),
                Select::make('fuel')->label('Fuel at pickup')->required()->native(false)
                    ->options(collect(range(8, 0))->mapWithKeys(fn (int $e) => [$e => Inspection::fuelLabel($e, true)])->all()),
            ])
            ->modalSubmitActionLabel('Save and start check-in')
            ->action(function (array $data, Action $action) {
                try {
                    app(RecordMissedPickup::class)->run($this->record, $this->staff(), $data['odometer'], $data['fuel']);
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Pickup reading saved')->send();

                return redirect(InspectionResource::getUrl('run', ['record' => app(ScheduleInspection::class)->run($this->record->refresh(), InspectionType::Return)]));
            });
    }

    public function needsPickupReading(): bool
    {
        return $this->record->status === ReservationStatus::CheckedOut && ! $this->record->inspection(InspectionType::Pickup)?->isCompleted();
    }

    public function checkInAction(): Action
    {
        return $this->inspectionAction('checkIn', 'Start check-in', InspectionType::Return, ReservationStatus::CheckedOut)->icon(Heroicon::OutlinedArrowUturnLeft)
            ->hidden(fn () => $this->needsPickupReading());
    }

    private function inspectionAction(string $name, string $label, InspectionType $type, ReservationStatus $status): Action
    {
        return Action::make($name)->label($label)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--accent'])
            ->visible(fn () => $this->record->status === $status && ! $this->record->inspection($type)?->isCompleted())
            ->action(function (Action $action, array $data) use ($type) {
                if ($type === InspectionType::Pickup && ($block = $this->record->refresh()->pickupBalanceBlock()) !== null) {
                    Notification::make()->danger()->title($block)->send();
                    $action->halt();
                }
                if ($type === InspectionType::Pickup && $this->record->cardNamesToCheck()) {
                    if (empty($data['cards_match'])) {
                        Notification::make()->danger()->title(StartInspection::CARD_NAMES)->send();
                        $action->halt();
                    }
                    app(ConfirmCardNames::class)->run($this->record, $this->staff());
                }
                if ($this->record->vehicle_id === null) {
                    Notification::make()->danger()->title('Assign a car to this booking first.')->send();
                    $action->halt();
                }
                $inspection = app(ScheduleInspection::class)->run($this->record, $type);

                return redirect(InspectionResource::getUrl('run', ['record' => $inspection]));
            });
    }

    public function driverAction(): Action
    {
        return Action::make('driver')->label('Review license')->icon(Heroicon::OutlinedIdentification)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => $this->record->customer !== null)
            ->url(fn () => CustomerResource::getUrl('view', ['record' => $this->record->customer_id]));
    }

    public function moneyAction(): Action
    {
        return Action::make('money')->label('Open Payments & deposits')->icon(Heroicon::OutlinedCreditCard)->size(Size::Large)
            ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
            ->visible(fn () => (bool) auth()->user()?->can(StaffPermission::TakePayments->value))
            ->url(fn () => PaymentResource::getUrl('index', ['tab' => 'all', 'tableSearch' => $this->record->number]));
    }

    // ── "Edit" menu ─────────────────────────────────────────────────

    public function changeDatesAction(): Action
    {
        return Action::make('changeDates')->label('Change dates')->icon(Heroicon::OutlinedCalendar)
            ->visible(fn () => in_array($this->record->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true))
            ->modalHeading('Change dates')
            ->modalDescription('Re-priced with today’s rates and rules, and the car is checked for the new dates. A higher price goes on the balance; a lower one goes on the refunds list.')
            ->fillForm(fn () => ['pickup_at' => $this->record->pickup_at->format('Y-m-d H:i'), 'return_at' => $this->record->return_at->format('Y-m-d H:i')])
            ->schema([
                DateTimePicker::make('pickup_at')->label('Pickup')->seconds(false)->minutesStep(15)->required()
                    ->disabled(fn () => $this->record->status === ReservationStatus::CheckedOut),
                DateTimePicker::make('return_at')->label('Return')->seconds(false)->minutesStep(15)->required()->after('pickup_at'),
            ])
            ->modalSubmitActionLabel('Re-price and save')
            ->action(function (array $data, Action $action) {
                $out = $this->record->status === ReservationStatus::CheckedOut;
                $type = $out ? BookingChangeType::Extend : BookingChangeType::Dates;
                try {
                    $change = app(ChangeBooking::class)->request($this->record, $type, $out
                        ? ['return_at' => (string) $data['return_at']]
                        : ['pickup_at' => (string) $data['pickup_at'], 'return_at' => (string) $data['return_at']], $this->staff());
                } catch (ValidationException $e) {
                    $this->fail($e, $action);
                }
                $diff = $change->difference_cents;
                Notification::make()->success()->title('Dates changed')
                    ->body(match (true) {
                        $diff > 0 => Money::format($diff).' more is now on the balance.',
                        $diff < 0 => Money::format(-$diff).' less. Any overpayment is on the refunds list.',
                        default => 'The price is the same.',
                    })->send();
            });
    }

    public function addChargeAction(): Action
    {
        return Action::make('addCharge')->label('Add charge')->icon(Heroicon::OutlinedPlusCircle)
            ->visible(fn () => in_array($this->record->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed], true)
                && (bool) auth()->user()?->can(StaffPermission::TakePayments->value))
            ->modalHeading('Add a charge')
            ->modalDescription('Goes on the bill and the balance, without tax. Collect it with a pay link or keep it from the deposit.')
            ->schema([
                Select::make('kind')->label('For')->required()->native(false)
                    ->options(collect(AddCharge::KINDS)->mapWithKeys(fn (LineKind $k) => [$k->value => $k->label()])->all()),
                TextInput::make('description')->label('Details')->maxLength(120)->placeholder('Toll on I-10, sand in the back seats…'),
                MoneyInput::make('amount')->label('Amount')->required(),
            ])
            ->modalSubmitActionLabel('Add charge')
            ->action(function (array $data, Action $action) {
                try {
                    app(AddCharge::class)->run($this->record, LineKind::from((string) $data['kind']), (string) ($data['description'] ?? ''), (int) $data['amount'], $this->staff()); // MoneyInput gives cents
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Charge added. Balance '.Money::format($this->record->refresh()->balance_cents))->send();
            });
    }

    public function resendConfirmationAction(): Action
    {
        return Action::make('resendConfirmation')->label('Resend confirmation')->icon(Heroicon::OutlinedEnvelope)
            ->visible(fn () => $this->record->customer !== null && in_array($this->record->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true))
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Email the confirmation to '.$this->record->customer?->email.' again?')
            ->modalSubmitActionLabel('Send')
            ->action(function () {
                $paid = $this->record->payments()->where('status', PaymentStatus::Succeeded)->whereNotNull('receipt_number')->oldest('id')->first();
                Mail::to((string) $this->record->customer?->email)->queue(new BookingConfirmed($this->record->id, $paid?->id));
                Notification::make()->success()->title('Confirmation sent')->send();
            });
    }

    public function noShowAction(): Action
    {
        return Action::make('noShow')->label('Mark no-show')->icon(Heroicon::OutlinedUserMinus)->color('danger')
            ->visible(fn () => $this->confirmed() && $this->record->pickup_at->isPast())
            ->modalHeading('Mark as no-show?')
            ->modalDescription('Frees the car and releases any deposit hold. Nothing is refunded automatically: decide that on Payments & deposits.')
            ->schema([Textarea::make('note')->label('Note (optional)')->rows(2)->maxLength(300)])
            ->modalSubmitActionLabel('Mark no-show')
            ->action(function (array $data, Action $action) {
                try {
                    app(MarkNoShow::class)->run($this->record, $this->staff(), $data['note'] ?? null);
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Marked as no-show')->send();
            });
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')->label('Cancel booking')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn () => in_array($this->record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true))
            ->modalHeading(fn () => 'Cancel #'.$this->record->number.'?')
            ->modalDescription(function () {
                $refund = app(RefundPolicy::class)->forCancellation($this->record, now());

                return $refund === null
                    ? 'The cancellation rule (rule 23) needs client approval, so enter the refund yourself or leave it empty to decide later.'
                    : 'Under rule 23 the renter gets '.Money::format($refund).' back. Change it below if the manager agreed something else.';
            })
            ->schema([
                TextInput::make('reason')->label('Reason')->required()->maxLength(200)->placeholder('Renter called to cancel'),
                MoneyInput::make('refund')->label('Refund to the card')
                    ->default(fn () => ($r = app(RefundPolicy::class)->forCancellation($this->record, now())) !== null ? Money::toInput($r) : null)
                    ->helperText(fn () => 'Paid so far: '.Money::format(app(RefundPolicy::class)->refundable($this->record)).'. Staff with refund rights send it from Payments & deposits.'),
            ])
            ->modalSubmitActionLabel('Cancel booking')
            ->action(function (array $data, Action $action) {
                $refund = isset($data['refund']) ? (int) $data['refund'] : null; // MoneyInput gives cents
                try {
                    app(CancelBooking::class)->run($this->record, (string) $data['reason'], $this->staff(), $refund);
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Booking cancelled')->body($refund ? Money::format($refund).' is on the refunds list.' : null)->send();
            });
    }

    /** Refunds are made per payment on Payments & deposits; this opens it on this booking's payments. */
    public function refundAction(): Action
    {
        return Action::make('refund')->label('Refund')->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn () => (bool) auth()->user()?->can(StaffPermission::ManageDepositsAndRefunds->value) && $this->record->paid_cents > $this->record->refunded_cents)
            ->url(fn () => PaymentResource::getUrl('index', ['tab' => 'all', 'tableSearch' => $this->record->number]));
    }

    /** Documents › Email to renter: one PDF as an attachment. */
    public function emailDocumentAction(): Action
    {
        return Action::make('emailDocument')->label('Email to renter')->icon(Heroicon::OutlinedEnvelope)->link()
            ->visible(fn () => $this->record->customer?->email !== null)
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Email '.mb_strtolower(Document::findOrFail((int) $arguments['document'])->type->label()).' to '.$this->record->customer?->email.'?')
            ->modalSubmitActionLabel('Send')
            ->action(function (array $arguments) {
                $document = Document::where('reservation_id', $this->record->id)->findOrFail((int) $arguments['document']);
                Mail::to((string) $this->record->customer?->email)->queue(new DocumentCopy($document->id));
                activity()->performedOn($this->record)->causedBy($this->staff())->log('Emailed '.mb_strtolower($document->type->label()).' to the renter');
                Notification::make()->success()->title('Sent to '.$this->record->customer?->email)->send();
            });
    }

    /** Documents › Regenerate: prints the PDF again as a new version (older versions stay on file). */
    public function regenerateDocumentAction(): Action
    {
        return Action::make('regenerateDocument')->label('Regenerate')->icon(Heroicon::OutlinedArrowPath)->link()
            ->requiresConfirmation()
            ->modalHeading('Make this PDF again?')
            ->modalDescription('It is printed from the booking as it is now, as a new version. The old version stays on file.')
            ->action(function (array $arguments) {
                $document = Document::where('reservation_id', $this->record->id)->findOrFail((int) $arguments['document']);
                $bytes = app(DocumentRebuilder::class)->bytes($document);
                $owner = $document->documentable ?? abort(404);
                $new = app(DocumentStore::class)->save($owner, $document->type, $bytes, $document->number, $this->staff()->id);
                activity()->performedOn($this->record)->causedBy($this->staff())->log('Regenerated '.mb_strtolower($document->type->label()).' (version '.$new->version.')');
                Notification::make()->success()->title($document->type->label().' made again · version '.$new->version)->send();
            });
    }

    /** Emails › click one: the email as the renter got it. */
    public function emailPreviewAction(): Action
    {
        return Action::make('emailPreview')->link()
            ->label(fn (array $arguments) => EmailLog::query()->whereKey((int) ($arguments['email'] ?? 0))->value('subject') ?? 'Email')
            ->modalHeading(fn (array $arguments) => EmailLog::findOrFail((int) $arguments['email'])->subject)
            ->modalDescription(function (array $arguments) {
                $email = EmailLog::query()->whereKey((int) $arguments['email'])->firstOrFail();

                return $email->to.' · '.$email->created_at->tz((string) config('app.timezone'))->format('M j, Y g:i A');
            })
            ->modalContent(function (array $arguments) {
                $email = EmailLog::where('reservation_id', $this->record->id)->findOrFail((int) $arguments['email']);

                return view('filament.reservations.email-preview', ['email' => $email]);
            })
            ->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Close');
    }

    public function assignJobAction(): Action
    {
        return Action::make('assignJob')->label('Assign driver')->icon(Heroicon::OutlinedTruck)->link()
            ->modalHeading(fn (array $arguments) => 'Who drives this '.mb_strtolower(DeliveryJob::findOrFail((int) $arguments['job'])->kind->label()).'?')
            ->fillForm(fn (array $arguments) => ['driver' => DeliveryJob::findOrFail((int) $arguments['job'])->assigned_to, 'notes' => DeliveryJob::findOrFail((int) $arguments['job'])->notes])
            ->schema([
                Select::make('driver')->label('Staff member')->native(false)
                    ->options(fn () => User::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Textarea::make('notes')->label('Notes for the driver')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data, array $arguments, Action $action) {
                $job = DeliveryJob::where('reservation_id', $this->record->id)->findOrFail((int) $arguments['job']);
                try {
                    app(UpdateDeliveryJob::class)->assign($job, $data['driver'] ? User::findOrFail((int) $data['driver']) : null, $this->staff(), $data['notes'] ?? null);
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
                Notification::make()->success()->title('Saved')->send();
            });
    }

    public function completeJobAction(): Action
    {
        return Action::make('completeJob')->label('Mark done')->icon(Heroicon::OutlinedCheck)->link()
            ->requiresConfirmation()->modalHeading('Mark this job done?')
            ->visible(fn (array $arguments) => DeliveryJob::find((int) ($arguments['job'] ?? 0))?->status === DeliveryJobStatus::ToDo)
            ->action(function (array $arguments, Action $action) {
                try {
                    app(UpdateDeliveryJob::class)->complete(DeliveryJob::where('reservation_id', $this->record->id)->findOrFail((int) $arguments['job']), $this->staff());
                } catch (ValidationException|AuthorizationException $e) {
                    $this->fail($e, $action);
                }
            });
    }
}

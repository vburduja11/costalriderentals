<?php

namespace App\Livewire\Manage;

use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Domain\Manage\Actions\CancelBooking;
use App\Domain\Manage\Actions\ChangeBooking;
use App\Domain\Manage\Actions\StartManagePayment;
use App\Domain\Manage\Actions\UpdateDriverLicense;
use App\Domain\Manage\BookingAccess;
use App\Domain\Manage\ChangePreview;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\PaymentSession;
use App\Domain\Payments\SavedCard;
use App\Domain\Settings\Policy;
use App\Enums\AgreementStatus;
use App\Enums\BookingChangeStatus;
use App\Enums\BookingChangeType;
use App\Enums\DriverApprovalStatus;
use App\Enums\ReservationStatus;
use App\Models\Addon;
use App\Models\BookingChange;
use App\Models\Driver;
use App\Models\Reservation;
use App\Support\Money;
use App\Support\UsStates;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Figma MB-02 "My booking dashboard" (desktop), MB-03 "Change dates", MB-M1/M2 (mobile).
 * Opened from a signed email link or after the 6-digit code; no accounts.
 */
class ManageBooking extends Component
{
    use WithFileUploads;

    #[Locked]
    public Reservation $reservation;

    /** dates, extend, extras, driver, license, cancel, pay */
    public ?string $panel = null;

    public string $newPickup = '';

    public string $newReturn = '';

    /** @var array<int|string, int|string> addon id => quantity */
    public array $addonQty = [];

    /** @var array<string, string> */
    public array $driver = ['full_name' => '', 'dob' => '', 'email' => '', 'license_region' => 'Florida', 'license_expires' => ''];

    public mixed $front = null;

    public mixed $back = null;

    #[Locked]
    public ?int $licenseDriverId = null;

    public string $cancelReason = '';

    /** Stripe Payment Element: set when a payment is ready to confirm. */
    #[Locked]
    public ?string $clientSecret = null;

    #[Locked]
    public ?int $payCents = null;

    #[Locked]
    public ?string $payLabel = null;

    public function mount(Reservation $reservation, BookingAccess $access): mixed
    {
        if (request()->hasValidSignature()) {
            $access->grant($reservation);
        }
        if (! $access->isGranted($reservation)) {
            session()->flash('manage.notice', 'For your security, enter your booking number to get a new code.');

            return $this->redirectRoute('manage');
        }
        $this->reservation = $reservation;

        // Staff pressed "Use another card for the deposit": open the card form straight away.
        if (request()->query('deposit') === 'card' && ($pending = SavedCard::pendingDepositCard($reservation)) !== null && $pending->stripe_payment_intent_id !== null) {
            $this->panel = 'deposit-card';
            $this->clientSecret = (string) app(PaymentGateway::class)->retrieveIntent($pending->stripe_payment_intent_id)->clientSecret;
            $this->payCents = $pending->amount_cents;
            $this->payLabel = 'Security deposit hold';
        }

        return null;
    }

    // ── Panels ──────────────────────────────────────────────────────

    public function open(string $panel, ?int $driverId = null): void
    {
        $this->guard();
        $this->resetErrorBag();
        $this->reset(['clientSecret', 'payCents', 'payLabel', 'front', 'back']);
        $r = $this->reservation;
        $this->panel = $panel;
        match ($panel) {
            'dates' => [$this->newPickup, $this->newReturn] = [$r->pickup_at->format('Y-m-d\TH:i'), $r->return_at->format('Y-m-d\TH:i')],
            'extend' => [$this->newPickup, $this->newReturn] = [$r->pickup_at->format('Y-m-d\TH:i'), $r->return_at->copy()->addDay()->format('Y-m-d\TH:i')],
            'extras' => $this->addonQty = $r->addons()->pluck('quantity', 'addon_id')->map(fn ($q) => (int) $q)->all(),
            'license' => $this->licenseDriverId = $driverId,
            default => null,
        };
    }

    public function close(): void
    {
        $this->panel = null;
        $this->reset(['clientSecret', 'payCents', 'payLabel']);
    }

    /** "+1 day", "+2 days", "+1 week" in the extend sheet (Figma MB-M2). */
    public function extendBy(int $days): void
    {
        $this->newReturn = $this->reservation->return_at->copy()->addDays($days)->format('Y-m-d\TH:i');
    }

    public function preview(): ?ChangePreview
    {
        $type = $this->changeType();
        if ($type === null) {
            return null;
        }

        return app(ChangeBooking::class)->preview($this->reservation, $type, $this->params($type));
    }

    // ── Changes ─────────────────────────────────────────────────────

    public function confirmChange(): void
    {
        $this->guard();
        $type = $this->changeType();
        if ($type === null) {
            return;
        }
        if ($type === BookingChangeType::Driver) {
            $this->validateDriver();
        }
        try {
            if ($type === BookingChangeType::Driver) {
                $d = $this->driver;
                $driver = app(UpdateDriverLicense::class)->newDriver($this->reservation, [
                    'full_name' => $d['full_name'], 'dob' => $d['dob'], 'email' => $d['email'] ?: null,
                    'license_region' => $d['license_region'], 'license_expires' => $d['license_expires'],
                ], $this->photos());
                $change = app(ChangeBooking::class)->request($this->reservation, $type, ['driver_id' => $driver->id]);
            } else {
                $change = app(ChangeBooking::class)->request($this->reservation, $type, $this->params($type));
            }
        } catch (ValidationException $e) {
            $this->addError('change', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->afterChange($change);
    }

    private function afterChange(BookingChange $change): void
    {
        if ($change->status === BookingChangeStatus::Applied) {
            $this->done($change->difference_cents < 0
                ? 'Done. Your booking is updated; we’ll refund '.Money::format(-$change->difference_cents).' to your card.'
                : 'Done. Your booking is updated.');

            return;
        }
        try {
            $this->startPayment(app(StartManagePayment::class)->forChange($change), $change->type->label());
        } catch (ValidationException $e) {
            $this->addError('change', (string) collect($e->errors())->flatten()->first());
        }
    }

    /** "Pay part of the balance": an amount in dollars, so the renter can use several cards. */
    public string $partAmount = '';

    public function payPart(): void
    {
        $this->guard();
        $balance = $this->reservation->balance_cents;
        $this->validate(['partAmount' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/']], [
            'partAmount.required' => 'Enter how much to pay with this card.',
            'partAmount.regex' => 'Enter an amount like 150 or 150.50.',
        ]);
        $cents = (int) round(((float) $this->partAmount) * 100);
        if ($cents < min(100, $balance) || $cents > $balance) {
            $this->addError('partAmount', 'Enter between $1.00 and '.Money::format($balance).'.');

            return;
        }
        try {
            $this->panel = 'pay';
            $this->startPayment(app(StartManagePayment::class)->forBalance($this->reservation, $cents), $cents === $balance ? 'Balance' : 'Part of the balance');
        } catch (ValidationException $e) {
            $this->addError('partAmount', (string) collect($e->errors())->flatten()->first());
        }
    }

    public function payBalance(): void
    {
        $this->guard();
        try {
            $this->panel = 'pay';
            $this->startPayment(app(StartManagePayment::class)->forBalance($this->reservation), 'Balance');
        } catch (ValidationException $e) {
            $this->addError('change', (string) collect($e->errors())->flatten()->first());
        }
    }

    private function startPayment(PaymentSession $session, string $label): void
    {
        $this->clientSecret = $session->clientSecret;
        $this->payCents = $session->payment->amount_cents;
        $this->payLabel = $label;
        $this->dispatch('manage-pay', clientSecret: $session->clientSecret,
            returnUrl: route('manage.paid', ['reservation' => $this->reservation->public_id]));
    }

    public function uploadLicense(): void
    {
        $this->guard();
        $driver = $this->reservation->drivers()->whereKey((int) $this->licenseDriverId)->first();
        if ($driver === null) {
            return;
        }
        $this->validate(['front' => ['nullable', 'image', 'max:12288'], 'back' => ['nullable', 'image', 'max:12288']]);
        try {
            app(UpdateDriverLicense::class)->replacePhotos($this->reservation, $driver, $this->photos());
        } catch (ValidationException $e) {
            $this->addError('change', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->done('Thanks! We got the new photo. Our team will check it before pickup.');
    }

    public function cancelBooking(): void
    {
        $this->guard();
        $this->validate(['cancelReason' => ['nullable', 'string', 'max:250']]);
        try {
            app(CancelBooking::class)->run($this->reservation, $this->cancelReason !== '' ? $this->cancelReason : 'Cancelled online by the renter');
        } catch (ValidationException $e) {
            $this->addError('change', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->done('Your booking is cancelled. We emailed you the details.');
    }

    private function done(string $message): void
    {
        $this->panel = null;
        $this->reset(['front', 'back', 'cancelReason']);
        $this->reservation->refresh();
        session()->flash('manage.done', $message);
    }

    // ── Helpers ─────────────────────────────────────────────────────

    private function guard(): void
    {
        abort_unless(app(BookingAccess::class)->isGranted($this->reservation), 403);
    }

    private function changeType(): ?BookingChangeType
    {
        return match ($this->panel) {
            'dates' => BookingChangeType::Dates,
            'extend' => BookingChangeType::Extend,
            'extras' => BookingChangeType::Extras,
            'driver' => BookingChangeType::Driver,
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function params(BookingChangeType $type): array
    {
        return match ($type) {
            BookingChangeType::Dates => ['pickup_at' => $this->newPickup, 'return_at' => $this->newReturn],
            BookingChangeType::Extend => ['return_at' => $this->newReturn],
            BookingChangeType::Extras => ['addons' => array_map('intval', $this->addonQty)],
            BookingChangeType::Driver => ['driver_id' => 0],
        };
    }

    private function validateDriver(): void
    {
        $this->validate([
            'driver.full_name' => ['required', 'string', 'min:3', 'max:120'],
            'driver.dob' => ['required', 'date', 'before:today'],
            'driver.email' => ['nullable', 'email:rfc', 'max:160'],
            'driver.license_region' => ['required', Rule::in(UsStates::values())],
            'driver.license_expires' => ['required', 'date', 'after:'.$this->reservation->return_at->toDateString()],
            'front' => ['required', 'image', 'max:12288'],
            'back' => ['required', 'image', 'max:12288'],
        ], [
            'driver.license_expires.after' => 'The license must be valid until after the return.',
            'front.required' => 'Add a photo of the front of the license.', 'back.required' => 'Add a photo of the back of the license.',
        ], ['driver.full_name' => 'full name', 'driver.dob' => 'date of birth', 'driver.license_region' => 'license state', 'driver.license_expires' => 'license expiry']);
    }

    /** @return array<string, string> side => bytes */
    private function photos(): array
    {
        $photos = [];
        foreach (['front' => $this->front, 'back' => $this->back] as $side => $file) {
            if ($file instanceof UploadedFile) {
                $photos[$side] = (string) $file->get();
            }
        }

        return $photos;
    }

    /** @return list<array{label: string, done: bool}> Figma progress strip */
    public function steps(): array
    {
        $r = $this->reservation;
        $at = fn (ReservationStatus ...$s) => in_array($r->status, $s, true);
        $agreement = $r->agreements()->latest('id')->first();
        $deposits = $r->deposits;

        return [
            ['label' => 'Booked', 'done' => ! $at(ReservationStatus::PendingPayment)],
            ['label' => 'Paid', 'done' => $r->paid_cents > 0 && $r->balance_cents === 0],
            ['label' => 'Agreement signed', 'done' => $agreement?->status === AgreementStatus::Signed],
            ['label' => 'Drivers verified', 'done' => $r->drivers->isNotEmpty() && $r->drivers->every(fn (Driver $d) => $d->approval_status === DriverApprovalStatus::Approved)],
            ['label' => 'Pickup', 'done' => $at(ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed)],
            ['label' => 'Return', 'done' => $at(ReservationStatus::Returned, ReservationStatus::Closed)],
            ['label' => 'Deposit released', 'done' => $at(ReservationStatus::Returned, ReservationStatus::Closed) && $deposits->every(fn ($d) => $d->status->isSettled())],
        ];
    }

    public function render(): View
    {
        $r = $this->reservation->load(['vehicleClass.showcase.photos', 'vehicle', 'customer', 'drivers.licenseImages', 'addons.addon', 'pickupPlace', 'returnPlace',
            'payments', 'deposits', 'refunds', 'agreements.document', 'inspections.document']);
        $policy = app(Policy::class);
        $agreement = $r->agreements->sortByDesc('id')->first();
        $tz = (string) config('app.timezone');

        return view('livewire.manage.manage-booking', [
            'r' => $r,
            'steps' => $this->steps(),
            'preview' => $this->panel !== null && $this->clientSecret === null ? $this->preview() : null,
            'agreement' => $agreement,
            'signUrl' => $agreement?->status === AgreementStatus::ReadyToSign && SendAgreementForSignature::onlineSigningAllowed($policy) ? SendAgreementForSignature::link($agreement) : null,
            'cancelRefund' => $this->panel === 'cancel' ? app(CancelBooking::class)->refundIfCancelledNow($r) : null,
            'cancelApproved' => $policy->isRuleApproved(23),
            'addons' => Addon::where('is_active', true)->where('shown_online', true)->orderBy('sort')->get(),
            'changeable' => $r->status === ReservationStatus::Confirmed,
            'extendable' => in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true),
            'publishableKey' => app(PaymentGateway::class)->publishableKey(),
            'daysToPickup' => (int) CarbonImmutable::now($tz)->startOfDay()->diffInDays($r->pickup_at->copy()->tz($tz)->startOfDay(), false),
            'site' => config('site'),
        ])->layout('components.site.layout', ['title' => "Booking {$r->number}", 'noindex' => true]);
    }
}

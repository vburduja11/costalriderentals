<?php

namespace App\Livewire\Booking;

use App\Domain\Booking\HoldExpired;
use App\Domain\Booking\HoldQuote;
use App\Domain\Booking\Quote;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Domain\Payments\PaymentPlans;
use App\Domain\Settings\Policy;
use App\Enums\PaymentPlan;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Component;
use LogicException;

/**
 * Booking step 5 — payment (Figma 87:3598, states 97:4162). Card details go from
 * the Stripe Payment Element straight to Stripe; we only create the PaymentIntent.
 *
 * @property-read Quote $quote
 * @property-read Reservation|null $reservation
 * @property-read list<PaymentPlan> $plans
 */
class PaymentStep extends Component
{
    public ReservationHold $hold;

    public string $plan = '';

    public bool $authorize = false;

    public bool $saveCard = false;

    public bool $smsOptIn = false;

    public ?string $problem = null;

    public function mount(ReservationHold $hold): void
    {
        $held = session('booking.holds', []);
        abort_unless(is_array($held) && in_array($hold->public_id, $held, true), 404);
        $this->hold = $hold->load(['vehicleClass.showcase.photos', 'pickupPlace', 'returnPlace']);

        $reservation = $this->reservation;
        if ($reservation !== null && $reservation->status !== ReservationStatus::PendingPayment) {
            $reservation->status === ReservationStatus::Cancelled ? $this->backToSearch() : $this->redirectRoute('book.confirmation', ['reservation' => $reservation->public_id]);

            return;
        }
        if ($reservation === null && ! $hold->isLive()) {
            $this->backToSearch();

            return;
        }
        $details = $hold->details ?? [];
        if (empty($details['renter'])) {
            $this->redirectRoute('book.drivers', ['hold' => $hold->public_id]);

            return;
        }
        if (empty($details['acknowledged_at'])) {
            $this->redirectRoute('book.review', ['hold' => $hold->public_id]);

            return;
        }

        $this->plan = $reservation->payment_plan->value ?? ($this->plans[0]->value ?? '');
        $this->smsOptIn = (bool) $reservation?->sms_opt_in;
        $this->problem = session('booking.payment_problem');
    }

    #[Computed]
    public function reservation(): ?Reservation
    {
        return $this->hold->reservation_id === null ? null : Reservation::find($this->hold->reservation_id);
    }

    #[Computed]
    public function quote(): Quote
    {
        return app(HoldQuote::class)->for($this->hold);
    }

    /** @return list<PaymentPlan> */
    #[Computed]
    public function plans(): array
    {
        return app(PaymentPlans::class)->offered();
    }

    /** Cents due now for each offered plan, for the summary and the Payment Element. */
    public function dueNow(?PaymentPlan $plan = null): int
    {
        $plan ??= PaymentPlan::tryFrom($this->plan) ?? PaymentPlan::Full;
        $total = $this->reservation->total_cents ?? $this->quote->totalCents();

        return app(PaymentPlans::class)->dueNowCents($plan, $total);
    }

    /**
     * Opens (or reuses) the booking and its PaymentIntent, then hands the client
     * secret to Stripe.js in the browser, which confirms the payment.
     */
    public function pay(StartBookingPayment $start): void
    {
        $this->problem = null;
        $this->validate([
            'plan' => ['required', 'in:'.implode(',', array_map(fn (PaymentPlan $p) => $p->value, $this->plans))],
            'authorize' => ['accepted'],
            'saveCard' => ['accepted'],
        ], [
            'plan.*' => 'Choose how you would like to pay.',
            'authorize.accepted' => 'Please authorize the payment to continue.',
            'saveCard.accepted' => 'We need to keep the card on file for the deposit and agreed charges.',
        ]);

        $key = 'book-pay:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->problem = 'Too many attempts. Please wait a minute and try again.';

            return;
        }
        RateLimiter::hit($key, 60);

        try {
            $session = $start->run($this->hold, PaymentPlan::from($this->plan), $this->smsOptIn);
        } catch (HoldExpired) {
            $this->backToSearch();

            return;
        } catch (LogicException $e) {
            $this->problem = $e->getMessage();

            return;
        } catch (PaymentGatewayException $e) {
            Log::error('Could not start a booking payment', ['hold' => $this->hold->public_id, 'error' => $e->getMessage()]);
            $this->problem = 'We could not reach our payment provider. You have not been charged. Please try again.';

            return;
        }

        $reservation = $session->payment->reservation;
        $owned = session('booking.reservations', []);
        session(['booking.reservations' => array_slice(array_values(array_unique([...(is_array($owned) ? $owned : []), $reservation->public_id])), -10)]);
        $this->hold->refresh();
        unset($this->reservation);

        $this->dispatch('stripe-confirm',
            clientSecret: $session->clientSecret,
            returnUrl: route('book.confirmation', ['reservation' => $reservation->public_id]),
        );
    }

    private function backToSearch(): void
    {
        session()->flash('booking.notice', 'Your vehicle hold expired, so we released it. Check availability again to continue — your dates are kept.');
        $this->redirectRoute('book', [
            'pickup_date' => $this->hold->pickup_at->toDateString(), 'pickup_time' => $this->hold->pickup_at->format('H:i'),
            'return_date' => $this->hold->return_at->toDateString(), 'return_time' => $this->hold->return_at->format('H:i'),
            'class' => $this->hold->vehicleClass->slug,
        ]);
    }

    public function render(): View
    {
        $policy = app(Policy::class);
        $class = $this->hold->vehicleClass;
        $plans = app(PaymentPlans::class);

        return view('livewire.booking.payment-step', [
            'publishableKey' => app(PaymentGateway::class)->publishableKey(),
            'plans' => $this->plans,
            'chargeable' => $this->reservation !== null || $this->quote->isChargeable(),
            'amounts' => collect($this->plans)->mapWithKeys(fn (PaymentPlan $p) => [$p->value => $this->dueNow($p)])->all(),
            'partPercent' => $plans->partPercent(),
            'total' => $this->reservation->total_cents ?? $this->quote->totalCents(),
            'deposit' => $class->deposit_cents,
            'depositTiming' => $policy->value('money.deposit_timing'),
            'depositStatus' => $policy->ruleStatus(9),
            'plansStatus' => $policy->ruleStatus(12),
            'heldUntil' => $this->reservation->payment_expires_at ?? $this->hold->expires_at,
            'money' => fn (int $c) => Money::format($c),
        ])->layout('components.site.layout', ['step' => 5, 'title' => 'Secure payment']);
    }
}

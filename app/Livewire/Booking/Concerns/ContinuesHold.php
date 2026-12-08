<?php

namespace App\Livewire\Booking\Concerns;

use App\Domain\Booking\HoldQuote;
use App\Domain\Booking\Quote;
use App\Domain\Payments\Actions\ReopenHold;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Livewire\Attributes\Computed;

/**
 * Steps 2–4 work on the customer's hold. Only the browser session that placed
 * the hold may open it (the address alone is not enough: step 3 holds personal
 * details). An expired hold sends the customer back to step 1 with their dates.
 *
 * @property-read Quote $quote
 */
trait ContinuesHold
{
    public ReservationHold $hold;

    public static function rememberHold(ReservationHold $hold): void
    {
        $held = session('booking.holds', []);
        $held = is_array($held) ? $held : [];
        $held[] = $hold->public_id;
        session(['booking.holds' => array_slice(array_values(array_unique($held)), -10)]);
    }

    protected function useHold(ReservationHold $hold): bool
    {
        $held = session('booking.holds', []);
        abort_unless(is_array($held) && in_array($hold->public_id, $held, true), 404);

        $this->hold = $hold->load(['vehicleClass.showcase.photos', 'pickupPlace', 'returnPlace']);

        // Back from the payment step: a paid booking goes to its confirmation, an unpaid one reopens.
        if ($hold->reservation_id !== null) {
            $reservation = Reservation::find($hold->reservation_id);
            if ($reservation !== null && in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
                $this->redirectRoute('book.confirmation', ['reservation' => $reservation->public_id]);

                return false;
            }
            app(ReopenHold::class)->run($hold);
            $hold->refresh();
        }

        if (! $hold->isLive()) {
            $this->backToSearch();

            return false;
        }

        return true;
    }

    /** 01b "hold expired": back to step 1 with the same dates and type. */
    protected function backToSearch(?string $message = null): void
    {
        session()->flash('booking.notice', $message ?? 'Your vehicle hold expired, so we released it. Check availability again to continue — your dates are kept.');

        $this->redirectRoute('book', [
            'pickup_date' => $this->hold->pickup_at->toDateString(),
            'pickup_time' => $this->hold->pickup_at->format('H:i'),
            'return_date' => $this->hold->return_at->toDateString(),
            'return_time' => $this->hold->return_at->format('H:i'),
            'class' => $this->hold->vehicleClass->slug,
        ]);
    }

    /** True when the hold is still live; otherwise redirects to step 1. */
    protected function ensureLive(): bool
    {
        $this->hold->refresh();
        if ($this->hold->isLive()) {
            return true;
        }
        $this->backToSearch();

        return false;
    }

    #[Computed]
    public function quote(): Quote
    {
        return app(HoldQuote::class)->for($this->hold);
    }
}

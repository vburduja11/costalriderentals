<?php

namespace App\Livewire\Booking;

use App\Domain\Booking\HoldQuote;
use App\Domain\Booking\RentalRequirements;
use App\Livewire\Booking\Concerns\ContinuesHold;
use App\Models\Addon;
use App\Models\ReservationHold;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Booking step 4 — review and rental requirements (Figma 84:3404). */
class ReviewStep extends Component
{
    use ContinuesHold;

    public bool $acknowledged = false;

    public bool $ready = false;

    public function mount(ReservationHold $hold): void
    {
        if (! $this->useHold($hold)) {
            return;
        }
        if (empty($hold->details['renter'])) {
            $this->redirectRoute('book.drivers', ['hold' => $hold->public_id]);

            return;
        }
        $this->ready = ! empty($hold->details['acknowledged_at']);
        $this->acknowledged = $this->ready;
    }

    public function proceed(): void
    {
        if (! $this->ensureLive()) {
            return;
        }
        $this->validate(['acknowledged' => ['accepted']], ['acknowledged.accepted' => 'Please confirm you have read the rental requirements.']);

        $this->hold->update(['details' => [...($this->hold->details ?? []), 'acknowledged_at' => now()->toIso8601String()]]);
        $this->redirectRoute('book.payment', ['hold' => $this->hold->public_id]);
    }

    public function render(): View
    {
        $details = $this->hold->details ?? [];
        $extras = Addon::query()->whereIn('id', array_keys($this->hold->addonQuantities()))->orderBy('sort')->pluck('name', 'id');

        return view('livewire.booking.review-step', [
            'requirements' => app(RentalRequirements::class)->all($this->hold->vehicleClass),
            'renter' => (array) ($details['renter'] ?? []),
            'drivers' => HoldQuote::additionalDrivers($this->hold),
            'extras' => collect($this->hold->addonQuantities())->map(fn (int $qty, int $id) => ($extras[$id] ?? 'Extra').($qty > 1 ? " × {$qty}" : ''))->values(),
        ])->layout('components.site.layout', ['step' => 4, 'title' => 'Review your trip']);
    }
}

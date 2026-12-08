<?php

namespace App\Livewire\Booking;

use App\Domain\Booking\Actions\ChangeHoldExtras;
use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\HoldExpired;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\TripWindow;
use App\Livewire\Booking\Concerns\ContinuesHold;
use App\Models\Addon;
use App\Models\ReservationHold;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Booking step 2 — extras (Figma 82:2597). Each change is reserved at once against stock.
 *
 * @property-read Collection<int, Addon> $addons
 * @property-read array<int, int|null> $free
 */
class ExtrasStep extends Component
{
    use ContinuesHold;

    /** Groups shown on the page, by the extra's icon. */
    public const GROUPS = [
        'family' => ['Family & child seats', 'Seats are inspected, cleaned and installed before pickup.', ['child']],
        'beach' => ['Beach gear', 'Ready in the vehicle at pickup. Return it with the car — sand is fine.', ['umbrella', 'chair', 'cooler', 'board']],
        'handy' => ['Handy extras', 'Small things that make the trip easier.', ['device', 'gift']],
    ];

    /** @var array<int|string, int> addon id => quantity */
    public array $qty = [];

    public string $group = 'all';

    /** @var array<int|string, string> addon id => message */
    public array $errorsFor = [];

    public function mount(ReservationHold $hold): void
    {
        if (! $this->useHold($hold)) {
            return;
        }
        foreach ($this->addons as $addon) {
            $this->qty[$addon->id] = (int) ($hold->addonQuantities()[$addon->id] ?? 0);
        }
    }

    /** @return Collection<int, Addon> */
    #[Computed]
    public function addons(): Collection
    {
        return Addon::query()->active()->where('shown_online', true)->orderBy('sort')->orderBy('name')->get();
    }

    /** @return array<int, int|null> addon id => units free for the trip, besides this hold's own */
    #[Computed]
    public function free(): array
    {
        $window = TripWindow::fromLocal($this->hold->pickup_at, $this->hold->return_at);
        $availability = app(AvailabilityService::class);

        return $this->addons->mapWithKeys(fn (Addon $a) => [$a->id => $availability->freeUnits($a, $window, $this->hold)])->all();
    }

    public function limitFor(Addon $addon): int
    {
        $free = $this->free[$addon->id] ?? null;

        return $free === null ? $addon->max_per_reservation : min($addon->max_per_reservation, $free);
    }

    public function change(int $addonId, int $delta, ChangeHoldExtras $action): void
    {
        $addon = $this->addons->firstWhere('id', $addonId);
        if ($addon === null) {
            return;
        }
        $before = $this->qty;
        $this->qty[$addonId] = max(0, min((int) ($this->qty[$addonId] ?? 0) + $delta, $addon->max_per_reservation));
        unset($this->errorsFor[$addonId]);

        try {
            $this->hold = $action->run($this->hold, $this->qty)->load(['vehicleClass.showcase.photos', 'pickupPlace', 'returnPlace']);
        } catch (NotAvailable $e) {
            $this->qty = $before;
            $this->errorsFor[$addonId] = $e->getMessage();
        } catch (HoldExpired) {
            $this->backToSearch();

            return;
        }

        unset($this->quote, $this->free);
    }

    public function continue(): void
    {
        if ($this->ensureLive()) {
            $this->redirectRoute('book.drivers', ['hold' => $this->hold->public_id]);
        }
    }

    public function render(): View
    {
        return view('livewire.booking.extras-step')
            ->layout('components.site.layout', ['step' => 2, 'title' => 'Add extras']);
    }
}

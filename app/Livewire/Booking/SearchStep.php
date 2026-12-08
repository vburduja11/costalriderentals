<?php

namespace App\Livewire\Booking;

use App\Domain\Booking\Actions\PlaceHold;
use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\DeliveryFeeCalculator;
use App\Domain\Booking\DeliveryFeeStatus;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\PriceQuoter;
use App\Domain\Booking\QuoteRequest;
use App\Domain\Booking\TripRules;
use App\Domain\Booking\TripWindow;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Models\Location;
use App\Models\VehicleClass;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use LogicException;
use Throwable;

/**
 * Booking step 1 — dates, places and the vehicle list (Figma 81:2131, 01b, 01c).
 *
 * @property-read Collection<int, Location> $places
 * @property-read Location|null $pickupPlace
 * @property-read Location|null $returnPlace
 * @property-read TripWindow|null $window
 * @property-read list<string> $problems
 * @property-read list<string> $placeProblems
 * @property-read list<array{class: VehicleClass, free: int, total: int|null, days: int, next: CarbonImmutable|null}> $results
 * @property-read list<array{class: VehicleClass, free: int, total: int|null, days: int, next: CarbonImmutable|null}> $shown
 */
class SearchStep extends Component
{
    #[Url(as: 'pickup_date')]
    public string $pickupDate = '';

    #[Url(as: 'pickup_time')]
    public string $pickupTime = '10:00';

    #[Url(as: 'return_date')]
    public string $returnDate = '';

    #[Url(as: 'return_time')]
    public string $returnTime = '10:00';

    /** Pre-selects a type from the homepage or a fleet page. */
    #[Url(as: 'class')]
    public string $classSlug = '';

    public ?int $pickupPlaceId = null;

    /** Null means "same as pickup". */
    public ?int $returnPlaceId = null;

    public string $pickupZip = '';

    public string $pickupAddress = '';

    public string $returnZip = '';

    public string $returnAddress = '';

    /** @var list<string> vehicle type slugs */
    public array $types = [];

    public ?int $passengers = null;

    public string $sort = 'recommended';

    public ?string $notice = null;

    public ?string $selectError = null;

    public function mount(): void
    {
        $this->pickupDate = $this->validDate($this->pickupDate) ?? now()->addDays(7)->toDateString();
        $this->returnDate = $this->validDate($this->returnDate) ?? CarbonImmutable::parse($this->pickupDate)->addDays(3)->toDateString();
        $this->pickupTime = $this->validTime($this->pickupTime);
        $this->returnTime = $this->validTime($this->returnTime);
        $this->pickupPlaceId = $this->places->firstWhere('type', LocationType::Office)->id ?? $this->places->first()?->id;
        if ($this->classSlug !== '' && VehicleClass::query()->bookable()->where('slug', $this->classSlug)->exists()) {
            $this->types = [$this->classSlug];
        }
        $notice = session('booking.notice');
        $this->notice = is_string($notice) ? $notice : null;
    }

    /** @return Collection<int, Location> */
    #[Computed]
    public function places(): Collection
    {
        return Location::query()->where('is_active', true)->where('shown_online', true)->orderBy('sort')->get();
    }

    #[Computed]
    public function pickupPlace(): ?Location
    {
        return $this->places->firstWhere('id', $this->pickupPlaceId);
    }

    #[Computed]
    public function returnPlace(): ?Location
    {
        return $this->returnPlaceId === null ? null : $this->places->firstWhere('id', $this->returnPlaceId);
    }

    #[Computed]
    public function window(): ?TripWindow
    {
        try {
            return TripWindow::fromLocal("{$this->pickupDate} {$this->pickupTime}", "{$this->returnDate} {$this->returnTime}");
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string> date and time problems (01b "invalid dates") */
    #[Computed]
    public function problems(): array
    {
        if ($this->validDate($this->pickupDate) === null || $this->validDate($this->returnDate) === null) {
            return ['Choose a pickup and a return date.'];
        }
        if ($this->window === null) {
            return ['The return must be after the pickup.'];
        }

        $delivery = collect([$this->pickupPlace, $this->returnPlace])->contains(fn (?Location $p) => $p !== null && $p->type !== LocationType::Office);

        return app(TripRules::class)->problems($this->window, $delivery);
    }

    /** @return list<string> place problems that stop online booking */
    #[Computed]
    public function placeProblems(): array
    {
        $problems = [];
        $calc = app(DeliveryFeeCalculator::class);
        foreach ([['pickup', $this->pickupPlace, $this->pickupZip], ['return', $this->returnPlace, $this->returnZip]] as [$which, $place, $zip]) {
            if ($place === null) {
                continue;
            }
            $fee = $calc->delivery($place, $this->cleanZip($zip));
            $label = $which === 'pickup' ? 'pickup' : 'return';
            $problems[] = match ($fee->status) {
                DeliveryFeeStatus::NeedsAddress => "Enter the ZIP code for your {$label} address.",
                DeliveryFeeStatus::NotServed => "We don’t deliver to ZIP {$zip} yet. Choose our office or call us.",
                DeliveryFeeStatus::QuoteByPhone => "{$place->name} is quoted by phone. Call ".config('site.phone').'.',
                default => null,
            };
        }

        return array_values(array_filter($problems));
    }

    /**
     * Every bookable type with its availability and price for the trip.
     *
     * @return list<array{class: VehicleClass, free: int, total: int|null, days: int, next: CarbonImmutable|null}>
     */
    #[Computed]
    public function results(): array
    {
        if ($this->problems !== [] || $this->window === null) {
            return [];
        }

        $availability = app(AvailabilityService::class);
        $quoter = app(PriceQuoter::class);
        $window = $this->window;
        $zipsOk = $this->placeProblems === [];

        $rows = [];
        foreach (VehicleClass::query()->bookable()->with('showcase.photos')->get() as $class) {
            $free = $availability->freeCars($class, $window);
            $quote = $quoter->quote(new QuoteRequest(
                vehicleClass: $class,
                window: $window,
                pickupPlace: $zipsOk ? $this->pickupPlace : null,
                returnPlace: $zipsOk ? ($this->returnPlace ?? $this->pickupPlace) : null,
                pickupZip: $this->cleanZip($this->pickupZip),
                returnZip: $this->returnPlace === null ? $this->cleanZip($this->pickupZip) : $this->cleanZip($this->returnZip),
            ));
            $rows[] = [
                'class' => $class,
                'free' => $free,
                'total' => $quote->totalCents(),
                'days' => $quote->billableDays,
                'next' => $free > 0 ? null : $this->nextAvailable($class, $window, $availability),
            ];
        }

        return $rows;
    }

    /** @return list<array{class: VehicleClass, free: int, total: int|null, days: int, next: CarbonImmutable|null}> */
    #[Computed]
    public function shown(): array
    {
        $rows = array_filter($this->results, fn (array $r) => ($this->types === [] || in_array($r['class']->slug, $this->types, true))
            && ($this->passengers === null || $r['class']->seats >= $this->passengers));

        usort($rows, fn (array $a, array $b) => match ($this->sort) {
            'price_low' => $a['class']->daily_rate_cents <=> $b['class']->daily_rate_cents,
            'price_high' => $b['class']->daily_rate_cents <=> $a['class']->daily_rate_cents,
            default => [$a['free'] === 0, $a['class']->sort] <=> [$b['free'] === 0, $b['class']->sort],
        });

        return $rows;
    }

    public function toggleType(string $slug): void
    {
        $this->types = in_array($slug, $this->types, true)
            ? array_values(array_diff($this->types, [$slug]))
            : [...$this->types, $slug];
    }

    public function clearFilters(): void
    {
        $this->types = [];
        $this->passengers = null;
    }

    /** "Change dates" on an unavailable card: move the trip to the next free day, same length. */
    public function moveTo(string $date): void
    {
        $from = $this->validDate($date);
        if ($from === null || $this->window === null) {
            return;
        }
        $days = (int) $this->window->pickupAt->startOfDay()->diffInDays($this->window->returnAt->startOfDay());
        $this->pickupDate = $from;
        $this->returnDate = CarbonImmutable::parse($from)->addDays($days)->toDateString();
        $this->selectError = null;
    }

    public function select(int $classId, PlaceHold $placeHold): void
    {
        $this->selectError = null;
        $this->notice = null;
        $this->validate($this->rules());

        if ($this->problems !== [] || $this->placeProblems !== [] || $this->window === null) {
            $this->selectError = $this->problems[0] ?? $this->placeProblems[0] ?? 'Check your dates.';

            return;
        }

        $key = 'book-hold:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->selectError = 'Too many attempts. Please wait a minute and try again.';

            return;
        }
        RateLimiter::hit($key, 60);

        $class = VehicleClass::query()->bookable()->whereKey($classId)->firstOrFail();

        try {
            $hold = $placeHold->run($class, $this->window, [], [
                'pickup_location_id' => $this->pickupPlaceId,
                'return_location_id' => $this->returnPlaceId,
                'pickup_zip' => $this->needsAddress($this->pickupPlace) ? $this->cleanZip($this->pickupZip) : null,
                'pickup_address' => $this->needsAddress($this->pickupPlace) ? trim($this->pickupAddress) : null,
                'return_zip' => $this->needsAddress($this->returnPlace) ? $this->cleanZip($this->returnZip) : null,
                'return_address' => $this->needsAddress($this->returnPlace) ? trim($this->returnAddress) : null,
            ]);
        } catch (NotAvailable $e) {
            $this->selectError = $e->getMessage(); // 01b "just booked"
            unset($this->results, $this->shown);

            return;
        } catch (LogicException) {
            $this->selectError = 'Online booking is not open yet. Please call '.config('site.phone').' to reserve.';

            return;
        }

        ExtrasStep::rememberHold($hold);
        $this->redirectRoute('book.extras', ['hold' => $hold->public_id]);
    }

    public function needsAddress(?Location $place): bool
    {
        return $place !== null && $place->fee_type === LocationFeeType::Zone;
    }

    /** @return list<string> "06:00" … "22:00" every 30 minutes */
    public function timeOptions(): array
    {
        $times = [];
        for ($m = 6 * 60; $m <= 22 * 60; $m += 30) {
            $times[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }

        return $times;
    }

    public function render(): View
    {
        return view('livewire.booking.search-step')
            ->layout('components.site.layout', ['title' => 'Choose your vehicle', 'description' => 'Choose dates and see live availability and prices for car rentals in Fort Walton Beach and Destin.']);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'pickupDate' => ['required', 'date_format:Y-m-d'],
            'returnDate' => ['required', 'date_format:Y-m-d'],
            'pickupTime' => ['required', 'date_format:H:i'],
            'returnTime' => ['required', 'date_format:H:i'],
            'pickupPlaceId' => ['required', 'integer', 'in:'.$this->places->pluck('id')->implode(',')],
            'returnPlaceId' => ['nullable', 'integer', 'in:'.$this->places->pluck('id')->implode(',')],
            'pickupZip' => $this->needsAddress($this->pickupPlace) ? ['required', 'regex:/^\d{5}$/'] : ['nullable'],
            'pickupAddress' => $this->needsAddress($this->pickupPlace) ? ['required', 'string', 'max:200'] : ['nullable'],
            'returnZip' => $this->needsAddress($this->returnPlace) ? ['required', 'regex:/^\d{5}$/'] : ['nullable'],
            'returnAddress' => $this->needsAddress($this->returnPlace) ? ['required', 'string', 'max:200'] : ['nullable'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['pickupZip' => 'ZIP code', 'returnZip' => 'ZIP code', 'pickupAddress' => 'address', 'returnAddress' => 'address'];
    }

    private function nextAvailable(VehicleClass $class, TripWindow $window, AvailabilityService $availability): ?CarbonImmutable
    {
        for ($d = 1; $d <= 14; $d++) {
            $later = new TripWindow($window->pickupAt->addDays($d), $window->returnAt->addDays($d));
            if ($availability->freeCars($class, $later) > 0) {
                return $later->pickupAt;
            }
        }

        return null;
    }

    private function cleanZip(string $zip): ?string
    {
        $zip = preg_replace('/\D/', '', $zip) ?? '';

        return strlen($zip) === 5 ? $zip : null;
    }

    private function validDate(string $value): ?string
    {
        try {
            return $value !== '' && CarbonImmutable::createFromFormat('Y-m-d', $value) !== null ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function validTime(string $value): string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : '10:00';
    }
}

<?php

namespace App\Livewire\Booking;

use App\Domain\Booking\LineKind;
use App\Domain\Booking\RentalRequirements;
use App\Domain\Settings\Policy;
use App\Livewire\Booking\Concerns\ContinuesHold;
use App\Models\ReservationHold;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

/**
 * Booking step 3 — who's driving (Figma 83:3108). Details are kept encrypted on
 * the hold until the booking is paid. License photos arrive in Phase 6.
 */
class DriversStep extends Component
{
    use ContinuesHold;

    /** @var array<string, string> */
    public array $renter = [
        'full_name' => '', 'dob' => '', 'email' => '', 'phone' => '',
        'address_line1' => '', 'city' => '', 'region' => '', 'zip' => '',
        'license_region' => '', 'license_expires' => '',
    ];

    /** @var list<array<string, string>> */
    public array $drivers = [];

    public bool $consent = false;

    public bool $ageConfirmed = false;

    public function mount(ReservationHold $hold): void
    {
        if (! $this->useHold($hold)) {
            return;
        }
        $details = $hold->details ?? [];
        $this->renter = array_merge($this->renter, array_map('strval', array_filter((array) ($details['renter'] ?? []), 'is_scalar')));
        $this->drivers = array_values(array_map(fn ($d) => array_merge(self::blankDriver(), array_map('strval', array_filter((array) $d, 'is_scalar'))), (array) ($details['drivers'] ?? [])));
        $this->consent = (bool) ($details['consent'] ?? false);
        $this->ageConfirmed = (bool) ($details['age_confirmed'] ?? false);
    }

    /** @return array<string, string> */
    public static function blankDriver(): array
    {
        return ['full_name' => '', 'dob' => '', 'email' => '', 'license_region' => '', 'license_expires' => ''];
    }

    public function maxDrivers(): ?int
    {
        $max = app(Policy::class)->value('drivers.max_additional_drivers');

        return is_numeric($max) ? (int) $max : null;
    }

    public function minAge(): ?int
    {
        return app(RentalRequirements::class)->minimumAge($this->hold->vehicleClass);
    }

    public function addDriver(): void
    {
        $max = $this->maxDrivers();
        if ($max !== null && count($this->drivers) >= $max) {
            $this->addError('drivers', "You can add up to {$max} additional ".str('driver')->plural($max).'.');

            return;
        }
        $this->drivers[] = self::blankDriver();
    }

    public function removeDriver(int $index): void
    {
        array_splice($this->drivers, $index, 1);
    }

    public function save(): void
    {
        if (! $this->ensureLive()) {
            return;
        }

        $this->renter['email'] = trim($this->renter['email']);
        $this->validate();

        $this->hold->update(['details' => [
            ...($this->hold->details ?? []),
            'renter' => array_map('trim', $this->renter),
            'drivers' => array_map(fn (array $d) => array_map('trim', $d), $this->drivers),
            'consent' => $this->consent,
            'age_confirmed' => $this->ageConfirmed,
        ]]);

        $this->redirectRoute('book.review', ['hold' => $this->hold->public_id]);
    }

    public function render(): View
    {
        return view('livewire.booking.drivers-step', [
            'requirement' => app(RentalRequirements::class)->find('age', $this->hold->vehicleClass),
            'driverFee' => $this->quote->line(LineKind::AdditionalDriver),
        ])->layout('components.site.layout', ['step' => 3, 'title' => 'Drivers']);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        $person = fn (string $prefix) => [
            "{$prefix}.full_name" => ['required', 'string', 'min:3', 'max:120'],
            "{$prefix}.dob" => ['required', 'date_format:Y-m-d', 'before:today', $this->oldEnough()],
            "{$prefix}.license_region" => ['required', 'string', 'max:80'],
            "{$prefix}.license_expires" => ['required', 'date_format:Y-m-d', $this->validThroughReturn()],
        ];

        $max = $this->maxDrivers();

        return [
            ...$person('renter'),
            'renter.email' => ['required', 'email:rfc', 'max:160'],
            'renter.phone' => ['required', 'string', 'regex:/^[\d\s().+-]{10,20}$/'],
            'renter.address_line1' => ['required', 'string', 'max:160'],
            'renter.city' => ['required', 'string', 'max:80'],
            'renter.region' => ['required', 'string', 'max:80'],
            'renter.zip' => ['required', 'string', 'max:12'],
            'drivers' => ['array', ...($max === null ? [] : ["max:{$max}"])],
            ...$person('drivers.*'),
            'drivers.*.email' => ['nullable', 'email:rfc', 'max:160'],
            'consent' => ['accepted'],
            'ageConfirmed' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'consent.accepted' => 'Please agree so we can verify the driver’s license.',
            'ageConfirmed.accepted' => 'Please confirm the driver’s age and license.',
            'renter.phone.regex' => 'Enter a phone number we can text, like (850) 555-0100.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'renter.full_name' => 'full legal name', 'renter.dob' => 'date of birth', 'renter.email' => 'email address',
            'renter.phone' => 'mobile phone', 'renter.address_line1' => 'address', 'renter.city' => 'city',
            'renter.region' => 'state', 'renter.zip' => 'ZIP code', 'renter.license_region' => 'license issuing state',
            'renter.license_expires' => 'license expiration date',
            'drivers.*.full_name' => 'driver’s name', 'drivers.*.dob' => 'date of birth',
            'drivers.*.license_region' => 'license issuing state', 'drivers.*.license_expires' => 'license expiration date',
        ];
    }

    private function oldEnough(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $min = $this->minAge();
            if ($min === null || ! is_string($value)) {
                return;
            }
            try {
                $age = (int) CarbonImmutable::parse($value)->diffInYears(CarbonImmutable::parse($this->hold->pickup_at));
            } catch (Throwable) {
                return;
            }
            if ($age < $min) {
                $fail("Drivers must be at least {$min} on the pickup date.");
            }
        };
    }

    private function validThroughReturn(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            try {
                $ok = is_string($value) && CarbonImmutable::parse($value)->endOfDay()->greaterThanOrEqualTo($this->hold->return_at);
            } catch (Throwable) {
                $ok = false;
            }
            if (! $ok) {
                $fail('The license must be valid through your return date.');
            }
        };
    }
}

<?php

namespace App\Livewire\Booking;

use App\Domain\Booking\LineKind;
use App\Domain\Booking\RentalRequirements;
use App\Domain\Drivers\LicenseVault;
use App\Domain\Settings\Policy;
use App\Enums\LicenseSide;
use App\Livewire\Booking\Concerns\ContinuesHold;
use App\Models\LicenseImage;
use App\Models\ReservationHold;
use App\Support\UsStates;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Booking step 3 — who's driving (Figma 83:3108). Details are kept encrypted on
 * the hold until the booking is paid. License photos go straight to the encrypted
 * private store (LicenseVault) as soon as they are chosen.
 */
class DriversStep extends Component
{
    use ContinuesHold, WithFileUploads;

    /**
     * Files being uploaded, keyed [slot][side]; emptied once stored.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $photos = [];

    /** @var array<string, string> */
    public array $renter = [
        'full_name' => '', 'dob' => '', 'email' => '', 'phone' => '',
        'address_line1' => '', 'city' => '', 'region' => '', 'zip' => '',
        'license_region' => '', 'license_expires' => '',
        'insurance_company' => '', 'insurance_policy' => '', 'insurance_expires' => '',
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
        foreach ($this->drivers as $i => $d) {
            if (! preg_match('/^[a-z0-9]{8}$/', $d['key'])) {
                $this->drivers[$i]['key'] = self::newKey();
            }
        }
        $this->consent = (bool) ($details['consent'] ?? false);
        $this->ageConfirmed = (bool) ($details['age_confirmed'] ?? false);
    }

    /** @return array<string, string> */
    public static function blankDriver(): array
    {
        return ['key' => self::newKey(), 'full_name' => '', 'dob' => '', 'email' => '', 'license_region' => '', 'license_expires' => ''];
    }

    /** Stable id for an additional driver, so photos stay with the right person when others are removed. */
    public static function newKey(): string
    {
        return Str::lower(Str::random(8));
    }

    /** Florida licenses need the front only; others need both sides (copy on Figma 83:3108). */
    public static function needsBack(string $region): bool
    {
        $r = mb_strtolower(trim($region));

        return $r !== '' && ! preg_match('/\b(florida|fl)\b/', $r);
    }

    /** Called by Livewire when a photo finishes uploading: photos.{slot}.{side}. */
    public function updatedPhotos(mixed $file, string $key): void
    {
        [$slot, $side] = array_pad(explode('.', $key), 2, '');
        $side = LicenseSide::tryFrom($side);
        $error = "photos.{$slot}.".($side === null ? 'front' : $side->value);
        $valid = $side && ($slot === 'renter' || in_array($slot, array_column($this->drivers, 'key'), true));

        try {
            if (! $valid || ! $file instanceof UploadedFile || ! $this->ensureLive()) {
                return;
            }
            $limit = 'license-upload:'.$this->hold->id;
            if (RateLimiter::tooManyAttempts($limit, 30)) {
                $this->addError($error, 'Too many uploads. Please wait a few minutes and try again.');

                return;
            }
            RateLimiter::hit($limit, 600);

            // Size and type are checked from the file itself, not its name or the browser's claim.
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer((string) $file->get());
            if ($file->getSize() > 10 * 1024 * 1024) {
                $this->addError($error, 'That photo is over 10 MB. Please upload a smaller one.');

                return;
            }
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $this->addError($error, 'Please upload a JPG or PNG photo.');

                return;
            }
            app(LicenseVault::class)->storeForHold($file, $this->hold, $slot, $side);
            $this->resetErrorBag($error);
        } catch (InvalidArgumentException $e) {
            $this->addError($error, $e->getMessage());
        } finally {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
            unset($this->photos[$slot]);
        }
    }

    /**
     * What is already stored for this checkout: [slot][side] => uploaded at.
     *
     * @return array<string, array<string, string>>
     */
    public function uploaded(): array
    {
        $out = [];
        LicenseImage::where('reservation_hold_id', $this->hold->id)->whereNull('purged_at')
            ->get(['slot', 'side', 'uploaded_at'])
            ->each(function (LicenseImage $i) use (&$out) {
                $out[(string) $i->slot][$i->side->value] = $i->uploaded_at->timezone(config('app.timezone'))->format('M j, g:i A');
            });

        return $out;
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
        $key = $this->drivers[$index]['key'] ?? null;
        array_splice($this->drivers, $index, 1);
        if ($key !== null) {
            LicenseImage::where('reservation_hold_id', $this->hold->id)->where('slot', $key)->get()
                ->each(fn (LicenseImage $i) => app(LicenseVault::class)->destroy($i));
        }
    }

    public function save(): void
    {
        if (! $this->ensureLive()) {
            return;
        }

        $this->renter['email'] = trim($this->renter['email']);
        $this->validate();
        $this->checkPhotos();

        $this->hold->update(['details' => [
            ...($this->hold->details ?? []),
            'renter' => array_map('trim', $this->renter),
            'drivers' => array_map(fn (array $d) => array_map('trim', $d), $this->drivers),
            'consent' => $this->consent,
            'age_confirmed' => $this->ageConfirmed,
        ]]);

        $this->redirectRoute('book.review', ['hold' => $this->hold->public_id]);
    }

    /** Every driver needs the front, and the back unless the license is from Florida. */
    private function checkPhotos(): void
    {
        $have = $this->uploaded();
        $people = [['renter', $this->renter['license_region']], ...array_map(fn (array $d) => [$d['key'], $d['license_region']], $this->drivers)];
        $errors = [];
        foreach ($people as [$slot, $region]) {
            if (! isset($have[$slot]['front'])) {
                $errors["photos.{$slot}.front"] = 'Upload a photo of the front of the license.';
            }
            if (self::needsBack($region) && ! isset($have[$slot]['back'])) {
                $errors["photos.{$slot}.back"] = 'Upload the back too — it’s needed for licenses from outside Florida.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function render(): View
    {
        return view('livewire.booking.drivers-step', [
            'uploaded' => $this->uploaded(),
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
            "{$prefix}.license_region" => ['required', Rule::in(UsStates::values())],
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
            'renter.insurance_company' => ['required', 'string', 'min:2', 'max:80'],
            'renter.insurance_policy' => ['required', 'string', 'min:4', 'max:40'],
            'renter.insurance_expires' => ['required', 'date_format:Y-m-d', $this->validThroughReturn('insurance policy')],
            'drivers' => ['array', ...($max === null ? [] : ["max:{$max}"])],
            ...$person('drivers.*'),
            'drivers.*.email' => ['nullable', 'email:rfc', 'max:160'],
            'drivers.*.key' => ['required', 'regex:/^[a-z0-9]{8}$/', 'distinct'],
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
            'renter.insurance_company' => 'insurance provider', 'renter.insurance_policy' => 'policy number', 'renter.insurance_expires' => 'policy expiration date',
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

    private function validThroughReturn(string $what = 'license'): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($what): void {
            try {
                $ok = is_string($value) && CarbonImmutable::parse($value)->endOfDay()->greaterThanOrEqualTo($this->hold->return_at);
            } catch (Throwable) {
                $ok = false;
            }
            if (! $ok) {
                $fail("The {$what} must be valid through your return date.");
            }
        };
    }
}

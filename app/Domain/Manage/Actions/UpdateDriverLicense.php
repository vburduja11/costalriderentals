<?php

namespace App\Domain\Manage\Actions;

use App\Domain\Drivers\LicenseVault;
use App\Domain\Operations\StaffAlerts;
use App\Enums\DriverApprovalStatus;
use App\Enums\LicenseSide;
use App\Models\Driver;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renter-side license work in Manage My Booking: a new photo when staff asked for one, and a
 * new driver (waiting for staff approval, like every driver). Photos go to the private encrypted store.
 */
final class UpdateDriverLicense
{
    public function __construct(private LicenseVault $vault) {}

    /** @param  array<string, string>  $photos  side value => image bytes */
    public function replacePhotos(Reservation $reservation, Driver $driver, array $photos): Driver
    {
        if (! $reservation->drivers()->whereKey($driver->id)->exists()) {
            throw ValidationException::withMessages(['license' => 'That driver is not on this booking.']);
        }
        if ($photos === []) {
            throw ValidationException::withMessages(['license' => 'Add a photo of the license.']);
        }

        $driver = DB::transaction(function () use ($driver, $photos) {
            foreach ($photos as $side => $bytes) {
                $side = LicenseSide::from($side);
                $driver->licenseImages()->where('side', $side)->get()->each(fn ($old) => $this->vault->destroy($old));
                $this->vault->storeForDriver($bytes, $driver, $side);
            }
            // Back in the staff queue: staff check licenses by hand.
            $driver->update(['approval_status' => DriverApprovalStatus::Pending, 'rejection_reason' => null]);

            return $driver;
        });
        app(StaffAlerts::class)->licenseWaiting($reservation, $driver);

        return $driver;
    }

    /**
     * A new driver, not on the booking yet: ChangeBooking adds them (after the fee is paid).
     *
     * @param  array{full_name: string, dob: string, email?: string|null, license_region: string, license_expires: string}  $person
     * @param  array<string, string>  $photos  side value => image bytes
     */
    public function newDriver(Reservation $reservation, array $person, array $photos): Driver
    {
        $name = preg_split('/\s+/', trim($person['full_name'])) ?: [];
        $last = count($name) > 1 ? (string) array_pop($name) : '';

        return DB::transaction(function () use ($person, $photos, $name, $last) {
            $driver = Driver::create([
                'first_name' => mb_substr(implode(' ', $name), 0, 80), 'last_name' => mb_substr($last, 0, 80),
                'email' => ($person['email'] ?? '') !== '' ? mb_strtolower(trim((string) $person['email'])) : null,
                'date_of_birth' => $person['dob'], 'license_state' => mb_substr($person['license_region'], 0, 80),
                'license_expires_on' => $person['license_expires'], 'approval_status' => DriverApprovalStatus::Pending,
            ]);
            foreach ($photos as $side => $bytes) {
                $this->vault->storeForDriver($bytes, $driver, LicenseSide::from($side));
            }

            return $driver;
        });
    }
}

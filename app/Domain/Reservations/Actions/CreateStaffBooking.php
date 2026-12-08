<?php

namespace App\Domain\Reservations\Actions;

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Booking\Actions\CreateReservationFromHold;
use App\Domain\Booking\Actions\PlaceHold;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\TripWindow;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Enums\InspectionType;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Mail\BookingConfirmed;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\User;
use App\Models\VehicleClass;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * "New reservation" for phone and walk-in renters (spec I4 CreateReservation wizard). Same
 * availability, prices and driver records as the website. Staff take the booking for the renter,
 * so it is confirmed at once with the whole amount as the balance: the renter pays with the link
 * in the confirmation email (Manage My Booking) or at the counter. Licenses are checked by hand.
 */
final class CreateStaffBooking
{
    public function __construct(
        private readonly PlaceHold $placeHold,
        private readonly CreateReservationFromHold $creator,
    ) {}

    /**
     * @param array{
     *     vehicle_class_id: int, pickup_at: string, return_at: string,
     *     pickup_location_id?: int|null, return_location_id?: int|null,
     *     pickup_address?: string|null, pickup_zip?: string|null, return_address?: string|null, return_zip?: string|null,
     *     addons?: array<int, int>,
     *     renter: array<string, string|null>,
     *     drivers?: list<array<string, string|null>>,
     *     source?: string, notes?: string|null, email_renter?: bool
     * } $data
     */
    public function run(array $data, User $staff): Reservation
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not make bookings.');
        }
        $fail = fn (string $m) => throw ValidationException::withMessages(['booking' => $m]);

        $class = VehicleClass::findOrFail($data['vehicle_class_id']);
        try {
            $window = TripWindow::fromLocal($data['pickup_at'], $data['return_at']);
        } catch (InvalidArgumentException) {
            $fail('The return must be after the pickup.');
        }
        if ($window->pickupAt->isPast() && $window->pickupAt->diffInMinutes(now()) > 60) {
            $fail('The pickup time has already passed.');
        }

        try {
            $hold = $this->placeHold->run($class, $window, $data['addons'] ?? [], array_filter([
                'pickup_location_id' => $data['pickup_location_id'] ?? null,
                'return_location_id' => $data['return_location_id'] ?? null,
                'pickup_address' => $data['pickup_address'] ?? null, 'pickup_zip' => $data['pickup_zip'] ?? null,
                'return_address' => $data['return_address'] ?? null, 'return_zip' => $data['return_zip'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''));
        } catch (NotAvailable|LogicException $e) {
            $fail($e->getMessage());
        }

        $drivers = array_map(fn (array $d) => [...$d, 'key' => ''], $data['drivers'] ?? []);
        $hold->update(['details' => [
            'renter' => $data['renter'], 'drivers' => $drivers,
            'acknowledged_at' => now()->toIso8601String(), 'taken_by_staff' => $staff->id,
        ]]);

        $source = ReservationSource::tryFrom($data['source'] ?? '') ?? ReservationSource::Phone;
        try {
            $reservation = DB::transaction(function () use ($hold, $source, $staff, $data) {
                $hold = ReservationHold::whereKey($hold->id)->lockForUpdate()->firstOrFail();
                $reservation = $this->creator->create($hold, null, false, $source, $staff, null);
                $reservation->update([
                    'status' => ReservationStatus::Confirmed, 'confirmed_at' => now(),
                    'internal_notes' => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
                ]);
                $hold->update(['released_at' => now()]);

                return $reservation;
            });
        } catch (LogicException $e) {
            $hold->update(['released_at' => now()]);
            $fail($e->getMessage());
        }

        app(PrepareAgreement::class)->run($reservation, $staff);
        app(ScheduleInspection::class)->run($reservation, InspectionType::Pickup);
        if (($data['email_renter'] ?? true) && $reservation->customer !== null) {
            Mail::to($reservation->customer->email)->queue(new BookingConfirmed($reservation->id, null));
        }

        return $reservation->refresh();
    }
}

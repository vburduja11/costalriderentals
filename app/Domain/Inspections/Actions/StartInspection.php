<?php

namespace App\Domain\Inspections\Actions;

use App\Domain\Customers\RenterInsurance;
use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Deposits\DepositRules;
use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Payments\SavedCard;
use App\Enums\DepositStatus;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Opens (or resumes) the iPad inspection. Pickup needs a paid booking with a car assigned;
 * return needs the car out with a finished pickup inspection to compare against.
 */
final class StartInspection
{
    public const NO_PICKUP = 'This car went out without a pickup inspection. On the booking, add the mileage and fuel it left with first.';

    public const CARD_NAMES = 'More than one card was used. Check that every card is in the renter’s or a listed driver’s name before the car goes out.';

    public function __construct(
        private ScheduleInspection $schedule,
        private DepositRules $rules,
        private PlaceDepositHold $placeHold,
    ) {}

    public function run(Reservation $reservation, InspectionType $type, User $staff): Inspection
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not run inspections.');
        }
        $fail = fn (string $m) => throw ValidationException::withMessages(['inspection' => $m]);

        $existing = $reservation->inspection($type);
        if ($existing?->isCompleted()) {
            $fail("The {$type->value} inspection for this booking is already done.");
        }
        if ($existing?->status === InspectionStatus::InProgress) {
            return $existing; // resume where they left off
        }

        match ($type) {
            InspectionType::Pickup => $reservation->status === ReservationStatus::Confirmed || $fail('Only a paid, confirmed booking can be checked out.'),
            InspectionType::Return => $reservation->status === ReservationStatus::CheckedOut || $fail('Only a car that is out with the renter can be checked in.'),
        };
        if ($reservation->vehicle_id === null) {
            $fail('Assign a car to this booking first.');
        }
        if ($type === InspectionType::Pickup && ($block = $reservation->pickupBalanceBlock()) !== null) {
            $fail($block); // owner override: OverridePickupBalance
        }
        if ($type === InspectionType::Pickup && SavedCard::pendingDepositCard($reservation) !== null) {
            $fail('Finish the deposit card on the iPad first (or start it again from the booking).');
        }
        if ($type === InspectionType::Pickup && ($insurance = RenterInsurance::problem($reservation)) !== null) {
            $fail($insurance);
        }
        if ($type === InspectionType::Pickup && $reservation->cardNamesToCheck()) {
            $fail(self::CARD_NAMES);
        }
        if ($type === InspectionType::Return && ! $reservation->inspection(InspectionType::Pickup)?->isCompleted()) {
            $fail(self::NO_PICKUP);
        }

        if ($type === InspectionType::Pickup && $this->rules->placeAutomatically('at_pickup')) {
            // Rule 9 "at pickup": the hold goes on before the walk-around; no car leaves without it.
            $deposit = $this->placeHold->run($reservation);
            if ($deposit->status === DepositStatus::Failed) {
                $fail(($deposit->note ?: 'The card declined the deposit hold.').' Use “Use another card for the deposit” so the renter enters a card on the iPad before the car goes out.');
            }
        }

        InspectionChecklist::ensure();
        $inspection = $existing ?? $this->schedule->run($reservation, $type);
        $inspection->update([
            'vehicle_id' => $reservation->vehicle_id, 'status' => InspectionStatus::InProgress,
            'current_step' => 1, 'started_at' => now(), 'performed_by' => $staff->id,
        ]);

        return $inspection->refresh();
    }
}

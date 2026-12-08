<?php

namespace App\Domain\Manage\Actions;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\LineKind;
use App\Domain\Booking\TripWindow;
use App\Domain\Manage\ChangePreview;
use App\Domain\Manage\ReservationQuote;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Settings\Policy;
use App\Enums\BookingChangeStatus;
use App\Enums\BookingChangeType;
use App\Enums\RefundReason;
use App\Enums\ReservationStatus;
use App\Models\Addon;
use App\Models\BookingChange;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Manage My Booking changes: change dates, extend, extras and one more driver (spec I5).
 * Each is re-priced from today's settings and re-checked for availability. A change that costs
 * more is applied only after it is paid; one that costs less is applied now and the difference
 * goes on the refunds list.
 */
final class ChangeBooking
{
    public function __construct(
        private ReservationQuote $quotes,
        private AvailabilityService $availability,
        private Policy $policy,
    ) {}

    /** @param  array<string, mixed>  $params  dates/extend: pickup_at, return_at · extras: addons · driver: driver_id */
    public function preview(Reservation $reservation, BookingChangeType $type, array $params): ChangePreview
    {
        $old = $this->quotes->quotedTotal($reservation);
        $fail = fn (string $why) => new ChangePreview([$why], [], $old, $old);

        $allowed = match ($type) {
            BookingChangeType::Extend => [ReservationStatus::Confirmed, ReservationStatus::CheckedOut],
            default => [ReservationStatus::Confirmed],
        };
        if (! in_array($reservation->status, $allowed, true)) {
            return $fail($type === BookingChangeType::Extend ? 'This booking can not be extended any more.' : 'This booking can no longer be changed online. Call us and we will help.');
        }
        if ($reservation->bookingChanges()->where('status', BookingChangeStatus::AwaitingPayment)->where('type', '!=', $type)->exists()) {
            return $fail('Finish or cancel the change you already started first.');
        }

        try {
            $window = match ($type) {
                BookingChangeType::Dates => TripWindow::fromLocal((string) $params['pickup_at'], (string) $params['return_at']),
                BookingChangeType::Extend => TripWindow::fromLocal($reservation->pickup_at, (string) $params['return_at']),
                default => TripWindow::fromLocal($reservation->pickup_at, $reservation->return_at),
            };
        } catch (InvalidArgumentException) {
            return $fail('The return must be after the pickup.');
        } catch (\Throwable) {
            return $fail('Pick a date and time.');
        }

        $problems = [];
        $warnings = [];
        if ($type === BookingChangeType::Dates && $window->pickupAt->lessThan(now()->addHour())) {
            $problems[] = 'The new pickup must be at least an hour from now.';
        }
        if ($type === BookingChangeType::Extend && ! $window->returnAt->greaterThan(CarbonImmutable::instance($reservation->return_at))) {
            $problems[] = 'Pick a return after your current one.';
        }
        if ($type === BookingChangeType::Dates && $window->pickupAt->equalTo(CarbonImmutable::instance($reservation->pickup_at))
            && $window->returnAt->equalTo(CarbonImmutable::instance($reservation->return_at))) {
            $problems[] = 'Those are your current dates.';
        }

        $addons = $this->quotes->bookedAddons($reservation);
        if ($type === BookingChangeType::Extras) {
            $addons = array_filter(array_map('intval', (array) ($params['addons'] ?? [])), fn (int $q) => $q > 0);
        }

        // The car class (or the very car already given to the renter) for the new times.
        if (in_array($type, [BookingChangeType::Dates, BookingChangeType::Extend], true) && $problems === []) {
            $free = $reservation->vehicle !== null
                ? $this->availability->isCarFree($reservation->vehicle, $window, $reservation->id)
                : $this->availability->freeCars($reservation->vehicleClass, $window, $reservation->id) > 0;
            if (! $free) {
                $problems[] = "Sorry, the {$reservation->vehicleClass->name} is not available for those dates.";
            }
        }
        // Extras with counted stock.
        foreach ($addons as $id => $qty) {
            $addon = Addon::find($id);
            if ($addon === null || ! $addon->is_active) {
                unset($addons[$id]);

                continue;
            }
            $units = $this->availability->freeUnits($addon, $window, null, $reservation->id);
            if ($units !== null && $units < $qty) {
                if ($type === BookingChangeType::Extras) {
                    $problems[] = $units === 0 ? "{$addon->name} is fully booked for your dates." : "Only {$units} × {$addon->name} left for your dates.";
                } else {
                    $warnings[] = "{$addon->name} is not available for the new dates, so it comes off your booking.";
                    unset($addons[$id]);
                }
            }
        }

        $newDriverAge = null;
        if ($type === BookingChangeType::Driver) {
            $driver = Driver::find((int) ($params['driver_id'] ?? 0));
            $newDriverAge = $driver?->ageOn($window->pickupAt);
            $min = $this->policy->value('drivers.min_age');
            $max = $this->policy->value('drivers.max_additional_drivers');
            if ($driver === null) {
                $problems[] = 'Add the driver’s details first.';
            } elseif (is_numeric($max) && $reservation->drivers->where('pivot.role', 'additional')->count() >= (int) $max) {
                $problems[] = 'This booking already has the most extra drivers allowed.';
            } elseif (is_numeric($min) && $newDriverAge !== null && $newDriverAge < (int) $min) {
                $problems[] = "Drivers must be at least {$min} on the pickup day.";
            }
        }

        $quote = $this->quotes->quote($reservation, $window, $addons, $type === BookingChangeType::Driver ? 1 : 0, $newDriverAge);
        if (! $quote->isChargeable()) {
            $problems[] = 'We can not price this change online yet. Call us and we will help.';
        }

        return new ChangePreview($problems, $warnings, $old, $quote->totalCents(), $quote, $window, $addons);
    }

    /**
     * Ask for the change. Returns the change; when it costs more, it waits for payment
     * (StartManagePayment::forChange), otherwise it is already applied.
     *
     * @param  array<string, mixed>  $params
     */
    public function request(Reservation $reservation, BookingChangeType $type, array $params, ?User $staff = null): BookingChange
    {
        $preview = $this->preview($reservation, $type, $params);
        if (! $preview->ok()) {
            throw ValidationException::withMessages(['change' => $preview->problems[0]]);
        }

        return DB::transaction(function () use ($reservation, $type, $params, $preview, $staff) {
            // A new request replaces an unpaid one of the same kind.
            $reservation->bookingChanges()->where('status', BookingChangeStatus::AwaitingPayment)->update(['status' => BookingChangeStatus::Abandoned]);
            $change = $reservation->bookingChanges()->create([
                'type' => $type,
                'payload' => array_filter([
                    'pickup_at' => $preview->window?->pickupAt->toIso8601String(),
                    'return_at' => $preview->window?->returnAt->toIso8601String(),
                    'addons' => $preview->addons,
                    'driver_id' => $params['driver_id'] ?? null,
                    'warnings' => $preview->warnings,
                ], fn ($v) => $v !== null),
                'old_total_cents' => $preview->oldTotalCents,
                'new_total_cents' => $preview->newTotalCents,
                'difference_cents' => $preview->differenceCents(),
                'status' => BookingChangeStatus::AwaitingPayment,
                'note' => $staff !== null ? "Made by {$staff->name}; any difference is on the balance." : null,
            ]);
            // Staff changes apply at once: a higher price simply goes on the balance to collect.
            if ($staff !== null || $preview->differenceCents() <= 0) {
                $this->apply($change);
            }

            return $change->refresh();
        });
    }

    /**
     * Make the change, re-checking availability. Called right away for changes that cost the same
     * or less, and by RecordPayment when the payment for one that costs more succeeds.
     * Returns false when the car or an extra was taken in the meantime (the change is declined).
     */
    public function apply(BookingChange $change): bool
    {
        if ($change->status !== BookingChangeStatus::AwaitingPayment) {
            return $change->status === BookingChangeStatus::Applied;
        }
        $reservation = Reservation::whereKey($change->reservation_id)->lockForUpdate()->firstOrFail();
        $p = $change->payload;
        $params = ['pickup_at' => $p['pickup_at'] ?? null, 'return_at' => $p['return_at'] ?? null, 'addons' => $p['addons'] ?? [], 'driver_id' => $p['driver_id'] ?? null];
        $change->update(['status' => BookingChangeStatus::Abandoned]); // so preview() does not see it as "another change"
        $preview = $this->preview($reservation, $change->type, $params);
        if (! $preview->ok() || $preview->quote === null || $preview->window === null) {
            $change->update(['status' => BookingChangeStatus::Declined, 'note' => $preview->problems[0] ?? 'Could not be applied.']);

            return false;
        }

        $this->quotes->apply($reservation, $preview->quote);
        if (in_array($change->type, [BookingChangeType::Dates, BookingChangeType::Extend], true)) {
            $miles = $this->policy->value('trip.miles_per_day');
            $reservation->update([
                'pickup_at' => $preview->window->pickupAt, 'return_at' => $preview->window->returnAt,
                'miles_allowed' => is_numeric($miles) ? (int) $miles * $preview->quote->billableDays : $reservation->miles_allowed,
            ]);
        }
        if ($change->type === BookingChangeType::Driver && ($driverId = $params['driver_id']) !== null) {
            $line = $preview->quote->line(LineKind::AdditionalDriver);
            $count = $reservation->drivers()->wherePivot('role', 'additional')->count() + 1;
            $reservation->drivers()->syncWithoutDetaching([(int) $driverId => ['role' => 'additional', 'fee_cents' => $line ? intdiv((int) $line->amountCents, $count) : 0]]);
        }
        $change->update(['status' => BookingChangeStatus::Applied, 'applied_at' => now(), 'new_total_cents' => $preview->newTotalCents,
            'difference_cents' => $preview->newTotalCents - $change->old_total_cents]);

        // Paid more than the new price: the difference goes on the refunds list for staff to send.
        $over = $reservation->paid_cents - $reservation->refunded_cents - $reservation->refresh()->total_cents;
        if ($change->difference_cents < 0 && $over > 0) {
            DB::afterCommit(fn () => app(RequestRefund::class)->run($reservation->refresh(), min($over, -$change->difference_cents), RefundReason::BookingChanged,
                $change->type->label().': '.Money::format(-$change->difference_cents).' less'));
        }

        return true;
    }
}

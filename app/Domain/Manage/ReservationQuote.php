<?php

namespace App\Domain\Manage;

use App\Domain\Booking\LineKind;
use App\Domain\Booking\PriceQuoter;
use App\Domain\Booking\Quote;
use App\Domain\Booking\QuoteLine;
use App\Domain\Booking\QuoteRequest;
use App\Domain\Booking\TripWindow;
use App\Enums\ReservationStatus;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\ReservationAddon;

/**
 * Prices a booking again with one thing changed (dates, extras, one more driver), from today's
 * settings, through the same PriceQuoter as the booking flow (spec I5 "re-price"). Also writes a
 * new price onto the booking, keeping lines added later (return charges, refunds).
 */
final class ReservationQuote
{
    /** The kinds the quoter writes; everything else on the bill was added after booking. */
    public const QUOTED = [LineKind::Rental, LineKind::Addon, LineKind::Delivery, LineKind::Collection,
        LineKind::Surcharge, LineKind::Underage, LineKind::AdditionalDriver, LineKind::Tax];

    public function __construct(private PriceQuoter $quoter) {}

    /** @param  array<int, int>|null  $addons  addon id => quantity; null keeps the booked extras */
    public function quote(Reservation $reservation, ?TripWindow $window = null, ?array $addons = null, int $moreDrivers = 0, ?int $newDriverAge = null): Quote
    {
        $reservation->loadMissing(['vehicleClass', 'pickupPlace', 'returnPlace', 'drivers']);
        $window ??= TripWindow::fromLocal($reservation->pickup_at, $reservation->return_at);
        $ages = $reservation->drivers->map(fn (Driver $d) => $d->ageOn($window->pickupAt))->filter(fn ($a) => $a !== null)->all();
        if ($newDriverAge !== null) {
            $ages[] = $newDriverAge;
        }

        return $this->quoter->quote(new QuoteRequest(
            vehicleClass: $reservation->vehicleClass,
            window: $window,
            pickupPlace: $reservation->pickupPlace,
            returnPlace: $reservation->returnPlace ?? $reservation->pickupPlace,
            pickupZip: $this->zip($reservation->pickup_address),
            returnZip: $this->zip($reservation->return_address) ?? $this->zip($reservation->pickup_address),
            addons: $addons ?? $this->bookedAddons($reservation),
            additionalDrivers: $reservation->drivers->where('pivot.role', 'additional')->count() + $moreDrivers,
            youngestDriverAge: $ages === [] ? null : (int) min($ages),
        ));
    }

    /** What the quoted part of the bill costs now (the old price to compare with). */
    public function quotedTotal(Reservation $reservation): int
    {
        return (int) $reservation->lines()->whereIn('kind', self::QUOTED)->sum('amount_cents');
    }

    /** @return array<int, int> */
    public function bookedAddons(Reservation $reservation): array
    {
        return $reservation->addons()->pluck('quantity', 'addon_id')->map(fn ($q) => (int) $q)->all();
    }

    /** Write the new price onto the booking. Call inside a transaction with the booking locked. */
    public function apply(Reservation $reservation, Quote $quote): void
    {
        $sum = fn (LineKind ...$kinds) => array_sum(array_map(fn (QuoteLine $l) => (int) $l->amountCents,
            array_filter($quote->lines, fn (QuoteLine $l) => in_array($l->kind, $kinds, true))));

        $reservation->lines()->whereIn('kind', self::QUOTED)->delete();
        $later = (int) $reservation->lines()->sum('amount_cents'); // return charges, refunds given back
        foreach ($quote->lines as $i => $line) {
            $reservation->lines()->create([
                'kind' => $line->kind, 'description' => $line->description, 'quantity' => $line->quantity,
                'unit_cents' => $line->unitCents, 'amount_cents' => (int) $line->amountCents,
                'taxable' => $line->taxable, 'addon_id' => $line->addonId, 'sort' => $i,
            ]);
        }
        $reservation->addons()->delete();
        foreach ($quote->linesOf(LineKind::Addon) as $line) {
            if ($line->addonId !== null) {
                ReservationAddon::create(['reservation_id' => $reservation->id, 'addon_id' => $line->addonId, 'quantity' => (int) $line->quantity,
                    'unit_price_cents' => $line->unitCents, 'total_cents' => $line->amountCents]);
            }
        }
        $total = $quote->totalCents() + $later;
        $closed = in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true);
        $reservation->update([
            'billable_days' => $quote->billableDays,
            'subtotal_cents' => $sum(LineKind::Rental),
            'addons_cents' => $sum(LineKind::Addon),
            'delivery_fee_cents' => $sum(LineKind::Delivery),
            'collection_fee_cents' => $sum(LineKind::Collection),
            'fees_cents' => $sum(LineKind::Surcharge, LineKind::Underage, LineKind::AdditionalDriver),
            'tax_cents' => $sum(LineKind::Tax),
            'total_cents' => $total,
            'balance_cents' => $closed ? 0 : max(0, $total - $reservation->paid_cents + $reservation->refunded_cents),
        ]);
    }

    /** The address is stored as array('line1', 'zip'). */
    private function zip(mixed $address): ?string
    {
        $zip = is_array($address) ? ($address['zip'] ?? null) : null;

        return is_string($zip) && $zip !== '' ? $zip : null;
    }
}

<?php

namespace App\Domain\Fleet;

use App\Models\Vehicle;
use Carbon\CarbonImmutable;

/**
 * Figma "Money from this car". Money in comes from reservations, which arrive
 * with bookings; until then it is honestly zero rather than invented.
 */
final class VehicleMoney
{
    public function __construct(private Vehicle $vehicle, private CarbonImmutable $today) {}

    public static function for(Vehicle $vehicle): self
    {
        return new self($vehicle, CarbonImmutable::now());
    }

    public function moneyInThisMonth(): int
    {
        return 0;
    }

    public function moneyInThisYear(): int
    {
        return 0;
    }

    public function daysRentedThisMonth(): int
    {
        return 0;
    }

    public function costsThisYear(): int
    {
        return (int) $this->vehicle->costs()
            ->whereBetween('incurred_on', [$this->today->startOfYear(), $this->today->endOfDay()])
            ->sum('amount_cents');
    }

    /** @return list<string> the cost types this year, for the "oil, tires, windshield" line */
    public function costTypesThisYear(): array
    {
        return array_values($this->vehicle->costs()
            ->whereBetween('incurred_on', [$this->today->startOfYear(), $this->today->endOfDay()])
            ->get()->map(fn ($c) => mb_strtolower($c->type->label()))->unique()->all());
    }

    public function leftAfterCosts(): int
    {
        return $this->moneyInThisYear() - $this->costsThisYear();
    }

    /** Average money in per rented day; null until the car has been rented. */
    public function perRentedDay(): ?int
    {
        $days = $this->rentedDaysThisYear();

        return $days > 0 ? intdiv($this->moneyInThisYear(), $days) : null;
    }

    /** Rented days this year. Reservations arrive in a later phase; until then there are none. */
    public function rentedDaysThisYear(): int
    {
        return 0;
    }

    /** @return list<array{month: string, cents: int, current: bool}> January to this month */
    public function monthly(): array
    {
        $months = [];
        for ($m = 1; $m <= $this->today->month; $m++) {
            $months[] = ['month' => $this->today->setMonth($m)->format('M'), 'cents' => 0, 'current' => $m === $this->today->month];
        }

        return $months;
    }
}

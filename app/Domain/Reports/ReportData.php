<?php

namespace App\Domain\Reports;

use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Figma "14 — Reports" (174:9384 overview, 180:9915 every car). All numbers come from the app's own
 * records: money in = card and cash payments taken (voided cash left out) (rental, balance, extras and deposit amounts kept) minus refunds
 * sent, in the period; a car is "rented" on each day a live or finished booking holds it.
 * "Left after costs" only counts the service and repair costs logged on the car.
 */
final class ReportData
{
    /** Booking statuses that count as a rental. */
    private const RENTED = [ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly CarbonImmutable $prevFrom;

    public readonly CarbonImmutable $prevTo;

    public function __construct(public readonly string $mode = 'month', ?CarbonImmutable $today = null)
    {
        $tz = (string) config('app.timezone');
        $today = ($today ?? CarbonImmutable::now($tz))->tz($tz);
        [$this->from, $this->to] = match ($mode) {
            'day' => [$today->startOfDay(), $today->endOfDay()],
            'week' => [$today->startOfWeek(), $today->endOfWeek()],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };
        [$this->prevFrom, $this->prevTo] = match ($mode) {
            'day' => [$this->from->subDay(), $this->to->subDay()],
            'week' => [$this->from->subWeek(), $this->to->subWeek()],
            default => [$this->from->subMonthNoOverflow()->startOfMonth(), $this->from->subMonthNoOverflow()->endOfMonth()],
        };
    }

    public function label(): string
    {
        return match ($this->mode) {
            'day' => $this->from->format('D, M j'),
            'week' => $this->from->format('M j').' – '.$this->to->format('M j'),
            default => $this->from->format('F Y'),
        };
    }

    public function prevLabel(): string
    {
        return match ($this->mode) {
            'day' => 'yesterday',
            'week' => 'last week',
            default => 'vs '.$this->prevFrom->format('F'),
        };
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to->addSecond());
    }

    public function moneyIn(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): int
    {
        [$from, $to] = [$from ?? $this->from, $to ?? $this->to];
        $in = (int) Payment::query()->whereNotNull('paid_at')->whereNull('voided_at')->whereBetween('paid_at', [$from, $to])->sum('captured_cents');
        $out = (int) Refund::query()->where('status', RefundStatus::Succeeded)->whereBetween('processed_at', [$from, $to])->sum('amount_cents');

        return $in - $out;
    }

    public function rentals(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): int
    {
        return $this->rentalsQuery($from ?? $this->from, $to ?? $this->to)->count();
    }

    /** @return array{web: int, phone: int, walk_in: int} */
    public function bySource(): array
    {
        $counts = $this->rentalsQuery($this->from, $this->to)->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source');

        return ['web' => (int) ($counts['web'] ?? 0), 'phone' => (int) ($counts['phone'] ?? 0), 'walk_in' => (int) ($counts['walk_in'] ?? 0)];
    }

    public function averageDays(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?float
    {
        $avg = $this->rentalsQuery($from ?? $this->from, $to ?? $this->to)->avg('billable_days');

        return $avg === null ? null : round((float) $avg, 1);
    }

    /** Share of car-days rented in the period, 0–100. */
    public function utilization(): int
    {
        $cars = $this->cars();
        $possible = $cars->count() * $this->days();

        return $possible === 0 ? 0 : (int) round($cars->sum('days') * 100 / $possible);
    }

    /**
     * Money in per bar: by day for a day or week, by week for a month.
     *
     * @return list<array{label: string, cents: int, current: bool}>
     */
    public function chart(): array
    {
        $bars = [];
        if ($this->mode === 'month') {
            for ($i = 5; $i >= 0; $i--) {
                $start = CarbonImmutable::now($this->from->tz)->startOfWeek()->subWeeks($i);
                $bars[] = ['label' => $start->format('M j'), 'cents' => $this->moneyIn($start, $start->endOfWeek()), 'current' => $i === 0];
            }
        } else {
            $end = $this->mode === 'week' ? $this->to->startOfDay() : $this->from;
            for ($i = 6; $i >= 0; $i--) {
                $day = $end->subDays($i);
                $bars[] = ['label' => $day->format('D j'), 'cents' => $this->moneyIn($day, $day->endOfDay()), 'current' => $day->isToday()];
            }
        }

        return $bars;
    }

    /**
     * Share of rentals per car type, most booked first.
     *
     * @return list<array{name: string, percent: int, cents: int, cars: int}>
     */
    public function popular(): array
    {
        $rentals = $this->rentalsQuery($this->from, $this->to)->with('vehicleClass')->get();
        $total = max(1, $rentals->count());
        $cars = $this->cars();

        return array_values($rentals->groupBy('vehicle_class_id')->map(fn (Collection $g) => [
            'name' => (string) $g->first()?->vehicleClass->name,
            'percent' => (int) round($g->count() * 100 / $total),
            'cents' => (int) $cars->where('classId', $g->first()?->vehicle_class_id)->sum('cents'),
            'cars' => $cars->where('classId', $g->first()?->vehicle_class_id)->count(),
        ])->sortByDesc('percent')->all());
    }

    /**
     * One row per car in service: days rented, money in, costs, left after costs, per rented day, verdict.
     *
     * @return Collection<int, array{vehicle: Vehicle, classId: int, days: int, percent: int, cents: int, costs: int, net: int, perDay: int|null, verdict: string}>
     */
    public function cars(): Collection
    {
        $days = $this->days();
        $vehicles = Vehicle::with('vehicleClass')->orderBy('unit_number')->get();
        $bookings = Reservation::query()->whereIn('status', self::RENTED)->whereNotNull('vehicle_id')
            ->where('pickup_at', '<=', $this->to)->where('return_at', '>=', $this->from)->get(['id', 'vehicle_id', 'pickup_at', 'return_at']);
        $money = Payment::query()->join('reservations', 'reservations.id', '=', 'payments.reservation_id')
            ->whereNotNull('payments.paid_at')->whereNull('payments.voided_at')->whereBetween('payments.paid_at', [$this->from, $this->to])->whereNotNull('reservations.vehicle_id')
            ->selectRaw('reservations.vehicle_id as vid, sum(payments.captured_cents) as cents')->groupBy('reservations.vehicle_id')->pluck('cents', 'vid');
        $refunds = Refund::query()->join('reservations', 'reservations.id', '=', 'refunds.reservation_id')
            ->where('refunds.status', RefundStatus::Succeeded)->whereBetween('refunds.processed_at', [$this->from, $this->to])->whereNotNull('reservations.vehicle_id')
            ->selectRaw('reservations.vehicle_id as vid, sum(refunds.amount_cents) as cents')->groupBy('reservations.vehicle_id')->pluck('cents', 'vid');
        $costs = VehicleCost::query()->whereBetween('incurred_on', [$this->from->toDateString(), $this->to->toDateString()])
            ->selectRaw('vehicle_id as vid, sum(amount_cents) as cents')->groupBy('vehicle_id')->pluck('cents', 'vid');
        $tz = $this->from->tz;

        $rows = $vehicles->map(function (Vehicle $v) use ($bookings, $money, $refunds, $costs, $days, $tz) {
            // Rental days as billed: each started 24 hours inside the period counts as a day.
            $seconds = 0;
            foreach ($bookings->where('vehicle_id', $v->id) as $b) {
                $start = max($this->from, CarbonImmutable::parse($b->pickup_at->format('Y-m-d H:i:s'), $tz));
                $end = min($this->to, CarbonImmutable::parse($b->return_at->format('Y-m-d H:i:s'), $tz));
                $seconds += max(0, $end->getTimestamp() - $start->getTimestamp());
            }
            $n = min($days, (int) ceil($seconds / 86400));
            $cents = (int) ($money[$v->id] ?? 0) - (int) ($refunds[$v->id] ?? 0);
            $cost = (int) ($costs[$v->id] ?? 0);

            return ['vehicle' => $v, 'classId' => $v->vehicle_class_id, 'days' => $n, 'percent' => $days ? (int) round($n * 100 / $days) : 0,
                'cents' => $cents, 'costs' => $cost, 'net' => $cents - $cost, 'perDay' => $n > 0 ? intdiv($cents, $n) : null, 'verdict' => ''];
        });

        $avg = $rows->avg('percent') ?? 0;
        $top = $rows->sortByDesc('cents')->first();
        $busiest = $rows->sortByDesc('days')->first();

        return $rows->map(function (array $row) use ($avg, $top, $busiest) {
            $row['verdict'] = match (true) {
                $row['cents'] > 0 && $row['vehicle']->is($top['vehicle'] ?? null) => 'Top earner',
                $row['days'] > 0 && $row['vehicle']->is($busiest['vehicle'] ?? null) => 'Busiest',
                $row['percent'] < 30 => 'Sitting idle',
                $row['percent'] >= $avg => 'Doing well',
                default => 'Average',
            };

            return $row;
        })->sortByDesc('cents')->values();
    }

    /**
     * Cars to look at: idle under 30% or costing more than they bring in.
     *
     * @return list<array{title: string, body: string}>
     */
    public function toWatch(): array
    {
        return array_values($this->cars()->filter(fn ($r) => $r['percent'] < 30 || $r['net'] < 0)->take(4)->map(fn ($r) => [
            'title' => $r['vehicle']->title().' · '.$r['vehicle']->unit_number,
            'body' => "Rented {$r['days']} of {$this->days()} days".($r['costs'] > 0 ? ' and needed '.Money::format($r['costs']).' of service' : '').'.'
                .($r['net'] < 0 ? ' It cost more than it brought in.' : ' Try a lower price or more visibility online.'),
        ])->all());
    }

    /** @return Builder<Reservation> */
    private function rentalsQuery(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Reservation::query()->whereIn('status', self::RENTED)->whereBetween('pickup_at', [$from, $to]);
    }
}

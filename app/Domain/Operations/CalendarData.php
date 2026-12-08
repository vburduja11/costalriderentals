<?php

namespace App\Domain\Operations;

use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleBlock;
use Carbon\CarbonImmutable;

/**
 * Data for the in-house reservation calendar (spec I4: no paid timeline library). Month: what
 * happens each day (pickups, returns, shop time, late cars). Day/week: one row per car with a bar
 * per booking, which staff drag to another car of the same type.
 */
final class CalendarData
{
    private const LIVE = [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed];

    private string $tz;

    public function __construct()
    {
        $this->tz = (string) config('app.timezone');
    }

    /**
     * Weeks (Monday first) covering the month; each day with its events.
     *
     * @return list<list<array{date: CarbonImmutable, inMonth: bool, isToday: bool, events: list<array<string, mixed>>}>>
     */
    public function month(CarbonImmutable $month): array
    {
        $first = $month->tz($this->tz)->startOfMonth();
        $start = $first->startOfWeek(CarbonImmutable::MONDAY);
        $end = $first->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        $events = [];
        $add = function (CarbonImmutable $day, array $event) use (&$events) {
            $events[$day->format('Y-m-d')][] = $event;
        };

        $reservations = Reservation::whereIn('status', self::LIVE)
            ->where(fn ($q) => $q->whereBetween('pickup_at', [$start, $end])->orWhereBetween('return_at', [$start, $end]))
            ->with(['vehicle', 'vehicleClass'])->orderBy('pickup_at')->get();
        $now = CarbonImmutable::now($this->tz);
        foreach ($reservations as $r) {
            $car = $r->vehicle ? $r->vehicle->model : $r->vehicleClass->name;
            $pickup = CarbonImmutable::instance($r->pickup_at)->tz($this->tz);
            $return = CarbonImmutable::instance($r->return_at)->tz($this->tz);
            if ($pickup->between($start, $end) && $r->status !== ReservationStatus::CheckedOut && ! in_array($r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true)) {
                $add($pickup, ['kind' => 'pickup', 'label' => "#{$r->number} {$car}", 'reservation' => $r->id]);
            } elseif ($pickup->between($start, $end)) {
                $add($pickup, ['kind' => 'rental', 'label' => "{$car} · ".trans_choice(':count day|:count days', $r->billable_days), 'reservation' => $r->id]);
            }
            $late = $r->status === ReservationStatus::CheckedOut && $return < $now;
            if ($return->between($start, $end) && ! $late) {
                $add($return, ['kind' => 'return', 'label' => "#{$r->number} {$car}", 'reservation' => $r->id]);
            }
        }
        foreach (Reservation::where('status', ReservationStatus::CheckedOut)->where('return_at', '<', $now)->with(['vehicle', 'vehicleClass'])->get() as $r) {
            if ($now->between($start, $end)) {
                $add($now, ['kind' => 'overdue', 'label' => "#{$r->number} ".($r->vehicle ? $r->vehicle->model : $r->vehicleClass->name), 'reservation' => $r->id]);
            }
        }
        $blocks = VehicleBlock::with('vehicle')->where('starts_at', '<=', $end)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $start))->get();
        foreach ($blocks as $b) {
            $day = CarbonImmutable::instance($b->starts_at)->tz($this->tz);
            $add($day < $start ? $start : $day, ['kind' => 'maintenance', 'label' => ($b->vehicle->model ?? 'Car').' · '.mb_strtolower($b->reason), 'reservation' => null]);
        }

        $weeks = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $weeks[intdiv((int) $start->diffInDays($day), 7)][] = [
                'date' => $day, 'inMonth' => $day->month === $first->month, 'isToday' => $day->isSameDay($now),
                'events' => $events[$day->format('Y-m-d')] ?? [],
            ];
        }

        return array_values($weeks);
    }

    /**
     * One row per car (and one per type for bookings without a car yet) over $days days.
     *
     * @return list<array{vehicle: Vehicle|null, label: string, sub: string, classId: int, bars: list<array{reservation: int, label: string, tone: string, start: int, span: int, movable: bool}>}>
     */
    public function timeline(CarbonImmutable $from, int $days): array
    {
        $from = $from->tz($this->tz)->startOfDay();
        $until = $from->addDays($days);
        $now = CarbonImmutable::now($this->tz);
        $slot = $days === 1 ? 3600 : 86400; // hours for one day, days for a week

        $bookings = Reservation::whereIn('status', self::LIVE)->where('pickup_at', '<', $until)->where('return_at', '>', $from)
            ->with(['customer', 'vehicleClass'])->orderBy('pickup_at')->get();
        $bar = function (Reservation $r) use ($from, $until, $slot, $days, $now) {
            $a = max($from->getTimestamp(), CarbonImmutable::instance($r->pickup_at)->getTimestamp());
            $b = min($until->getTimestamp(), CarbonImmutable::instance($r->return_at)->getTimestamp());
            $cols = $days === 1 ? 24 : $days;
            $start = (int) floor(($a - $from->getTimestamp()) / $slot);
            $span = max(1, (int) ceil(($b - $from->getTimestamp()) / $slot) - $start);

            return [
                'reservation' => $r->id,
                'label' => ($r->customer?->last_name ?: '#'.$r->number).' · #'.$r->number,
                'tone' => match (true) {
                    $r->status === ReservationStatus::CheckedOut && $r->return_at < $now => 'overdue',
                    $r->status === ReservationStatus::CheckedOut => 'rental',
                    in_array($r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true) => 'done',
                    $r->status === ReservationStatus::PendingPayment => 'pending',
                    default => 'pickup',
                },
                'start' => min($start, $cols - 1), 'span' => min($span, $cols - min($start, $cols - 1)),
                'movable' => in_array($r->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true),
            ];
        };

        $blocks = VehicleBlock::where('starts_at', '<', $until)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $from))->get();
        $blockBar = function (VehicleBlock $b) use ($from, $until, $slot, $days) {
            $cols = $days === 1 ? 24 : $days;
            $a = max($from->getTimestamp(), CarbonImmutable::instance($b->starts_at)->getTimestamp());
            $z = min($until->getTimestamp(), $b->ends_at ? CarbonImmutable::instance($b->ends_at)->getTimestamp() : $until->getTimestamp());
            $start = min((int) floor(($a - $from->getTimestamp()) / $slot), $cols - 1);

            return ['reservation' => 0, 'label' => ucfirst($b->reason), 'tone' => 'maintenance', 'start' => $start,
                'span' => min(max(1, (int) ceil(($z - $from->getTimestamp()) / $slot) - $start), $cols - $start), 'movable' => false];
        };

        $rows = [];
        $cars = Vehicle::whereNot('status', VehicleStatus::Retired)->with('vehicleClass')->orderBy('vehicle_class_id')->orderBy('unit_number')->get();
        foreach ($cars->groupBy('vehicle_class_id') as $classId => $group) {
            foreach ($group as $car) {
                $rows[] = ['vehicle' => $car, 'label' => $car->make.' '.$car->model, 'sub' => $car->unit_number.' · '.$car->vehicleClass->name, 'classId' => (int) $classId,
                    'bars' => [...array_values($bookings->where('vehicle_id', $car->id)->map($bar)->all()), ...array_values($blocks->where('vehicle_id', $car->id)->map($blockBar)->all())]];
            }
            $loose = $bookings->whereNull('vehicle_id')->where('vehicle_class_id', $classId);
            if ($loose->isNotEmpty()) {
                $rows[] = ['vehicle' => null, 'label' => 'No car yet', 'sub' => $group->first()?->vehicleClass->name ?? '', 'classId' => (int) $classId,
                    'bars' => array_values($loose->map($bar)->all())];
            }
        }

        return $rows;
    }
}

<?php

namespace App\Domain\Operations;

use App\Domain\Drivers\DriverQueue;
use App\Domain\Reservations\ReservationProgress;
use App\Enums\DeliveryJobKind;
use App\Enums\DeliveryJobStatus;
use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Models\DeliveryJob;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the Operations Dashboard (Figma 175:9332) and the Counter show: today's pickups and returns,
 * delivery jobs, the next thing coming, late cars, and the short "Needs you" list (spec I4).
 */
final class TodayBoard
{
    private CarbonImmutable $now;

    private CarbonImmutable $start;

    private CarbonImmutable $end;

    public function __construct(?CarbonImmutable $now = null)
    {
        $this->now = ($now ?? CarbonImmutable::now())->tz((string) config('app.timezone'));
        $this->start = $this->now->startOfDay();
        $this->end = $this->now->endOfDay();
    }

    /** @return Builder<Reservation> */
    public function pickupsQuery(): Builder
    {
        return Reservation::where('status', ReservationStatus::Confirmed)->whereBetween('pickup_at', [$this->start, $this->end]);
    }

    /** @return Builder<Reservation> */
    public function returnsQuery(): Builder
    {
        return Reservation::where('status', ReservationStatus::CheckedOut)->whereBetween('return_at', [$this->start, $this->end]);
    }

    /** @return Builder<Reservation> */
    public function lateQuery(): Builder
    {
        return Reservation::where('status', ReservationStatus::CheckedOut)->where('return_at', '<', $this->now);
    }

    /**
     * Today's pickups and returns (and late cars) in time order, delivery and collection jobs folded in.
     *
     * @return Collection<int, array{at: CarbonImmutable, kind: string, reservation: Reservation, job: DeliveryJob|null, title: string, subtitle: string, badge: array{label: string, tone: string}}>
     */
    public function schedule(): Collection
    {
        $with = ['customer', 'vehicleClass', 'vehicle', 'drivers', 'agreements', 'deliveryJobs.zone', 'deliveryJobs.assignee', 'pickupPlace'];
        $pickups = $this->pickupsQuery()->with($with)->get()->map(fn (Reservation $r) => $this->item($r, 'pickup'));
        $returns = Reservation::where('status', ReservationStatus::CheckedOut)->where('return_at', '<=', $this->end)
            ->with($with)->get()->map(fn (Reservation $r) => $this->item($r, 'return'));

        $items = $pickups->concat($returns)->sortBy(fn (array $i) => $i['at']->getTimestamp())->values();
        $next = $items->first(fn (array $i) => $i['at'] >= $this->now->subMinutes(30) && $i['kind'] === 'pickup');
        if ($next !== null) {
            $items = $items->map(fn (array $i) => $i['reservation']->is($next['reservation']) && $i['kind'] === 'pickup' && $i['badge']['tone'] === 'success'
                ? [...$i, 'badge' => ['label' => 'Next up', 'tone' => 'info']] : $i);
        }

        return $items;
    }

    /** @return array{at: CarbonImmutable, kind: string, reservation: Reservation, job: DeliveryJob|null, title: string, subtitle: string, badge: array{label: string, tone: string}} */
    private function item(Reservation $r, string $kind): array
    {
        $pickup = $kind === 'pickup';
        $at = CarbonImmutable::instance($pickup ? $r->pickup_at : $r->return_at)->tz((string) config('app.timezone'));
        $job = $r->deliveryJobs->first(fn (DeliveryJob $j) => $j->kind === ($pickup ? DeliveryJobKind::Delivery : DeliveryJobKind::Collection) && $j->status !== DeliveryJobStatus::Cancelled);
        $car = $r->vehicle?->title() ?? $r->vehicleClass->name;
        $where = match (true) {
            $job !== null => ($pickup ? 'Delivery' : 'Collection').' · '.($job->zone->name ?? $job->addressLine()),
            default => $pickup ? 'Pickup' : 'Return',
        };
        $progress = ReservationProgress::for($r);

        $badge = match (true) {
            ! $pickup && $at < $this->now => ['label' => 'Late · '.$this->lateText($at), 'tone' => 'danger'],
            $job !== null && $job->assigned_to === null && $job->status === DeliveryJobStatus::ToDo => ['label' => 'Assign driver', 'tone' => 'warning'],
            $pickup && $r->vehicle_id === null => ['label' => 'Assign car', 'tone' => 'warning'],
            $pickup && ! $progress->driversApproved() => ['label' => 'Driver needs approval', 'tone' => 'warning'],
            $pickup && $r->balance_cents > 0 => ['label' => 'Balance '.Money::format($r->balance_cents), 'tone' => 'warning'],
            $pickup && ! $progress->agreementSigned() => ['label' => 'Not signed', 'tone' => 'warning'],
            $pickup => ['label' => 'Ready', 'tone' => 'success'],
            default => ['label' => 'On time', 'tone' => 'success'],
        };

        return [
            'at' => $at, 'kind' => $pickup ? 'pickup' : 'return', 'reservation' => $r, 'job' => $job,
            'title' => $r->customer?->fullName() ?? '#'.$r->number,
            'subtitle' => $where.' · '.$car, 'badge' => $badge,
        ];
    }

    /**
     * The next pickup or return still to happen today. Late cars are on 'Needs you', as in Figma.
     *
     * @return array{kind: string, reservation: Reservation, at: CarbonImmutable}|null
     */
    public function nextUp(): ?array
    {
        $pickup = Reservation::where('status', ReservationStatus::Confirmed)->where('pickup_at', '>=', $this->now->subHours(2))->where('pickup_at', '<=', $this->end)
            ->with(['customer', 'vehicleClass', 'vehicle', 'drivers', 'agreements'])->orderBy('pickup_at')->first();
        $return = $this->returnsQuery()->where('return_at', '>=', $this->now)->with(['customer', 'vehicleClass', 'vehicle'])->orderBy('return_at')->first();
        if ($pickup === null && $return === null) {
            return null;
        }
        $usePickup = $return === null || ($pickup !== null && $pickup->pickup_at <= $return->return_at);
        $r = $usePickup ? $pickup : $return;
        assert($r !== null);

        return ['kind' => $usePickup ? 'pickup' : 'return', 'reservation' => $r, 'at' => CarbonImmutable::instance($usePickup ? $r->pickup_at : $r->return_at)];
    }

    /** @return array{pickups: int, nextPickup: ?CarbonImmutable, returns: int, nextReturn: ?CarbonImmutable, late: int, lateText: ?string, ready: int, fleet: int, deliveries: int, collections: int} */
    public function stats(): array
    {
        $nextPickup = $this->pickupsQuery()->where('pickup_at', '>=', $this->now)->min('pickup_at');
        $nextReturn = $this->returnsQuery()->where('return_at', '>=', $this->now)->min('return_at');
        $firstLate = $this->lateQuery()->with(['vehicle', 'vehicleClass'])->orderBy('return_at')->first();
        $fleet = Vehicle::whereNot('status', VehicleStatus::Retired)->count();
        $out = Reservation::where('status', ReservationStatus::CheckedOut)->whereNotNull('vehicle_id')->pluck('vehicle_id');
        $ready = Vehicle::where('status', VehicleStatus::Available)->whereNotIn('id', $out)->count();
        $jobs = DeliveryJob::where('status', '!=', DeliveryJobStatus::Cancelled)->whereBetween('scheduled_at', [$this->start, $this->end])->get();

        return [
            'pickups' => $this->pickupsQuery()->count(),
            'nextPickup' => $nextPickup ? CarbonImmutable::parse($nextPickup, (string) config('app.timezone')) : null,
            'returns' => $this->returnsQuery()->count(),
            'nextReturn' => $nextReturn ? CarbonImmutable::parse($nextReturn, (string) config('app.timezone')) : null,
            'late' => $this->lateQuery()->count(),
            'lateText' => $firstLate ? ($firstLate->vehicle?->title() ?? $firstLate->vehicleClass->name).' · '.$this->lateText(CarbonImmutable::instance($firstLate->return_at)) : null,
            'ready' => $ready, 'fleet' => $fleet,
            'deliveries' => $jobs->where('kind', DeliveryJobKind::Delivery)->count(),
            'collections' => $jobs->where('kind', DeliveryJobKind::Collection)->count(),
        ];
    }

    /**
     * Figma "Needs you": the few things only a person can sort out, most urgent first.
     *
     * @return list<array{tone: 'danger'|'warning'|'info', icon: string, title: string, body: string, action: string, reservation: Reservation|null}>
     */
    public function needsYou(int $limit = 6): array
    {
        $items = [];
        foreach ($this->lateQuery()->with(['customer', 'vehicle', 'vehicleClass'])->orderBy('return_at')->get() as $r) {
            $items[] = ['tone' => 'danger', 'icon' => 'phone', 'action' => 'call', 'reservation' => $r,
                'title' => ($r->vehicle?->title() ?? $r->vehicleClass->name).' is '.$this->lateText(CarbonImmutable::instance($r->return_at)),
                'body' => ($r->customer?->fullName() ?? '#'.$r->number).' · was due '.$r->return_at->tz((string) config('app.timezone'))->format('g:i A')];
        }
        $soon = $this->now->addHours(48);
        $drivers = app(DriverQueue::class)->drivers()->with('reservations')->limit(10)->get();
        foreach ($drivers as $d) {
            /** @var Driver $d */
            $r = $d->reservations->sortBy('pickup_at')->first();
            if ($r === null || $r->pickup_at > $soon) {
                continue;
            }
            $items[] = ['tone' => 'warning', 'icon' => 'identification', 'action' => 'driver', 'reservation' => $r,
                'title' => "Approve {$d->first_name}'s license",
                'body' => 'Pickup '.$this->when(CarbonImmutable::instance($r->pickup_at))];
        }
        foreach (Deposit::where('status', DepositStatus::Held)->whereHas('reservation', fn (Builder $q) => $q->whereIn('status', [ReservationStatus::Returned, ReservationStatus::Closed]))->with('reservation.vehicle', 'reservation.vehicleClass')->get() as $dep) {
            $r = $dep->reservation;
            $items[] = ['tone' => 'warning', 'icon' => 'wrench', 'action' => 'deposit', 'reservation' => $r,
                'title' => 'Deposit to decide · '.($r->vehicle?->title() ?? $r->vehicleClass->name),
                'body' => 'Returned '.$this->when(CarbonImmutable::instance($r->checked_in_at ?? $r->return_at)).' · keep or release'];
        }
        foreach (Deposit::whereIn('status', [DepositStatus::Held, DepositStatus::Renewing])->whereBetween('expires_at', [$this->now, $soon])
            ->whereHas('reservation', fn (Builder $q) => $q->where('status', ReservationStatus::CheckedOut))->with('reservation.customer')->get() as $dep) {
            $items[] = ['tone' => 'warning', 'icon' => 'clock', 'action' => 'deposit', 'reservation' => $dep->reservation,
                'title' => 'Deposit hold ends '.$this->when(CarbonImmutable::instance($dep->expires_at ?? $this->now)), 'body' => ($dep->reservation->customer?->fullName() ?? '').' · the car is still out'];
        }
        foreach (Payment::where('status', PaymentStatus::RequiresPaymentMethod)->whereNotNull('failure_message')->where('updated_at', '>=', $this->now->subDays(3))
            ->whereHas('reservation', fn (Builder $q) => $q->whereIn('status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut]))
            ->with('reservation.customer')->latest('updated_at')->limit(5)->get() as $p) {
            $items[] = ['tone' => 'danger', 'icon' => 'credit-card', 'action' => 'payment', 'reservation' => $p->reservation,
                'title' => 'Payment failed · '.Money::format($p->amount_cents), 'body' => ($p->reservation->customer?->fullName() ?? '').' · '.$p->failure_message];
        }
        foreach (Reservation::where('status', ReservationStatus::Confirmed)->where('balance_cents', '>', 0)->whereBetween('pickup_at', [$this->now->subHours(2), $soon])
            ->with('customer')->orderBy('pickup_at')->limit(5)->get() as $r) {
            $items[] = ['tone' => 'warning', 'icon' => 'banknotes', 'action' => 'pay-link', 'reservation' => $r,
                'title' => Money::format($r->balance_cents).' still to pay', 'body' => ($r->customer?->fullName() ?? '').' · pickup '.$this->when(CarbonImmutable::instance($r->pickup_at))];
        }
        foreach (DeliveryJob::where('status', DeliveryJobStatus::ToDo)->whereNull('assigned_to')->whereBetween('scheduled_at', [$this->now->subHours(2), $this->end->addDay()])
            ->with('reservation.customer')->orderBy('scheduled_at')->get() as $job) {
            $items[] = ['tone' => 'warning', 'icon' => 'truck', 'action' => 'job', 'reservation' => $job->reservation,
                'title' => 'Assign a driver for the '.mb_strtolower($job->kind->label()), 'body' => $this->when($job->scheduled_at).' · '.$job->addressLine()];
        }
        $refunds = Refund::where('status', RefundStatus::Pending)->count();
        if ($refunds > 0) {
            $items[] = ['tone' => 'info', 'icon' => 'arrow-uturn-left', 'action' => 'refunds', 'reservation' => null,
                'title' => $refunds === 1 ? '1 refund to send' : "{$refunds} refunds to send", 'body' => 'On Payments & deposits'];
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * Figma "Today at the counter" (154:3712): what is left, what is done, who to verify.
     *
     * @return array{pickupsLeft: int, pickupsDone: int, returnsLeft: int, returnsDone: int, toVerify: int, verifyToday: int, overdue: int, overdueSince: ?CarbonImmutable}
     */
    public function counterStats(): array
    {
        $pickedUp = Reservation::whereIn('status', [ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed])
            ->whereBetween('checked_out_at', [$this->start, $this->end])->count();
        $returned = Reservation::whereIn('status', [ReservationStatus::Returned, ReservationStatus::Closed])
            ->whereBetween('checked_in_at', [$this->start, $this->end])->count();
        $drivers = app(DriverQueue::class)->drivers()->with('reservations')->get();
        $firstLate = $this->lateQuery()->min('return_at');

        return [
            'pickupsLeft' => $this->pickupsQuery()->count(), 'pickupsDone' => $pickedUp,
            'returnsLeft' => $this->returnsQuery()->count() + $this->lateQuery()->where('return_at', '<', $this->start)->count(), 'returnsDone' => $returned,
            'toVerify' => $drivers->count(),
            'verifyToday' => $drivers->filter(fn (Driver $d) => $d->reservations->contains(fn (Reservation $r) => $r->pickup_at >= $this->start && $r->pickup_at <= $this->end))->count(),
            'overdue' => $this->lateQuery()->count(),
            'overdueSince' => $firstLate ? CarbonImmutable::parse($firstLate, (string) config('app.timezone')) : null,
        ];
    }

    /** @return list<array{label: string, count: int, tone: string}> Figma "Fleet right now" */
    public function fleetNow(): array
    {
        $out = Reservation::where('status', ReservationStatus::CheckedOut)->whereNotNull('vehicle_id')->pluck('vehicle_id');
        $cars = Vehicle::whereNot('status', VehicleStatus::Retired)->get(['id', 'status']);
        $rented = $cars->whereIn('id', $out)->count();

        return [
            ['label' => 'Ready to rent', 'count' => $cars->where('status', VehicleStatus::Available)->whereNotIn('id', $out)->count(), 'tone' => 'teal'],
            ['label' => 'On rental', 'count' => $rented, 'tone' => 'blue'],
            ['label' => 'Maintenance', 'count' => $cars->where('status', VehicleStatus::Maintenance)->whereNotIn('id', $out)->count(), 'tone' => 'gold'],
            ['label' => 'Out of service', 'count' => $cars->where('status', VehicleStatus::OutOfService)->whereNotIn('id', $out)->count(), 'tone' => 'red'],
        ];
    }

    private function lateText(CarbonImmutable $due): string
    {
        $minutes = (int) $due->diffInMinutes($this->now);

        return match (true) {
            $minutes < 60 => "{$minutes} min late",
            $minutes < 60 * 24 => intdiv($minutes, 60).' hr late',
            default => intdiv($minutes, 60 * 24).' '.(intdiv($minutes, 60 * 24) === 1 ? 'day' : 'days').' late',
        };
    }

    private function when(CarbonImmutable $at): string
    {
        $at = $at->tz((string) config('app.timezone'));

        return match (true) {
            $at->isSameDay($this->now) => 'today at '.$at->format('g:i A'),
            $at->isSameDay($this->now->addDay()) => 'tomorrow at '.$at->format('g:i A'),
            $at->isSameDay($this->now->subDay()) => 'yesterday',
            default => $at->format('D, M j'),
        };
    }
}

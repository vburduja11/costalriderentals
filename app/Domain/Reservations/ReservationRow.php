<?php

namespace App\Domain\Reservations;

use App\Enums\DriverApprovalStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Driver;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/** How a booking reads in the Reservations list (Figma 162:4095): status badge, dates line and money. */
final class ReservationRow
{
    public function __construct(private readonly Reservation $r) {}

    /** @return array{label: string, tone: string, icon: string} */
    public function status(): array
    {
        $r = $this->r;
        $today = now()->tz((string) config('app.timezone'));
        $licenseOpen = $r->drivers->contains(fn (Driver $d) => $d->approval_status !== DriverApprovalStatus::Approved);

        return match (true) {
            $r->status === ReservationStatus::CheckedOut && $r->return_at->isPast() => ['label' => 'Overdue', 'tone' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
            $r->status === ReservationStatus::CheckedOut => ['label' => 'On rental', 'tone' => 'info', 'icon' => 'heroicon-o-information-circle'],
            $r->status === ReservationStatus::Confirmed && $licenseOpen => ['label' => 'License to review', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
            $r->status === ReservationStatus::Confirmed && $r->pickup_at->tz((string) config('app.timezone'))->isSameDay($today) => ['label' => 'Pickup today', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
            $r->status === ReservationStatus::Confirmed => ['label' => 'Confirmed', 'tone' => 'success', 'icon' => 'heroicon-o-check-circle'],
            $r->status === ReservationStatus::PendingPayment => ['label' => 'Waiting for payment', 'tone' => 'info', 'icon' => 'heroicon-o-clock'],
            in_array($r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true) => ['label' => 'Completed', 'tone' => 'neutral', 'icon' => 'heroicon-o-information-circle'],
            default => ['label' => $r->status->label(), 'tone' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
        };
    }

    /** @return array{title: string, sub: string} */
    public function dates(): array
    {
        $r = $this->r;
        $sub = match ($r->status) {
            ReservationStatus::CheckedOut => $r->return_at->isPast() ? 'Was due '.$r->return_at->format('g:i A') : 'Returns '.$r->return_at->format('g:i A').($r->return_at->isToday() ? ' today' : ' '.$r->return_at->format('M j')),
            ReservationStatus::Returned, ReservationStatus::Closed => 'Returned',
            ReservationStatus::Cancelled, ReservationStatus::NoShow => ($r->status === ReservationStatus::NoShow ? 'No-show ' : 'Cancelled ').($r->cancelled_at?->format('M j') ?? ''),
            default => trans_choice(':count day|:count days', $r->billable_days).($r->pickup_at->isToday() ? ' · pickup today' : ''),
        };

        return ['title' => $r->pickup_at->format('M j').' → '.$r->return_at->format('M j'), 'sub' => trim($sub)];
    }

    /** @return array{title: string, sub: string|null} */
    public function money(): array
    {
        $r = $this->r;
        if ($r->refunds->contains(fn ($f) => $f->status === RefundStatus::Pending)) {
            return ['title' => 'Refund due', 'sub' => null];
        }

        return match (true) {
            $r->balance_cents > 0 && $r->status !== ReservationStatus::PendingPayment => ['title' => Money::format($r->total_cents), 'sub' => Money::format($r->balance_cents).' due'],
            $r->status === ReservationStatus::PendingPayment => ['title' => Money::format($r->total_cents), 'sub' => 'Not paid yet'],
            default => ['title' => Money::format($r->paid_cents - $r->refunded_cents), 'sub' => null],
        };
    }

    // Tab scopes. Filament passes the query by parameter name, so callers name it $query.

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function upcoming(Builder $query): Builder
    {
        return $query->whereIn('status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed])->where('pickup_at', '>', now()->endOfDay());
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function today(Builder $query): Builder
    {
        [$a, $b] = [now()->startOfDay(), now()->endOfDay()];

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $p) => $p->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment])->whereBetween('pickup_at', [$a, $b]))
            ->orWhere(fn (Builder $p) => $p->where('status', ReservationStatus::CheckedOut)->where('return_at', '<=', $b)));
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function pickups(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::Confirmed)->whereBetween('pickup_at', [now()->startOfDay(), now()->endOfDay()]);
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function returns(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::CheckedOut)->where('return_at', '<=', now()->endOfDay());
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function onRental(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::CheckedOut);
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function completed(Builder $query): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Returned, ReservationStatus::Closed]);
    }

    /**
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public static function cancelled(Builder $query): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Cancelled, ReservationStatus::NoShow]);
    }
}

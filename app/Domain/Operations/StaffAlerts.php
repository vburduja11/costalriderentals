<?php

namespace App\Domain\Operations;

use App\Enums\DepositStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;

/**
 * The staff bell (spec I4): new online booking, license waiting for review, deposit about to
 * expire, payment failed. Database notifications only; nothing leaves the building.
 */
final class StaffAlerts
{
    public function newOnlineBooking(Reservation $r): void
    {
        $r->loadMissing(['customer', 'vehicleClass']);
        $this->send(StaffPermission::ManageBookings, Notification::make()->success()->icon('heroicon-o-calendar-days')
            ->title("New booking #{$r->number}")
            ->body(($r->customer?->fullName() ?? 'A renter').' · '.$r->vehicleClass->name.' · '.$r->pickup_at->format('D, M j g:i A').'. License to review.')
            ->actions([$this->open($r)]));
    }

    public function licenseWaiting(Reservation $r, Driver $driver): void
    {
        $this->send(StaffPermission::ApproveDrivers, Notification::make()->warning()->icon('heroicon-o-identification')
            ->title("{$driver->first_name}'s license is waiting for review")
            ->body("#{$r->number} · pickup ".$r->pickup_at->format('D, M j g:i A'))
            ->actions([$this->open($r)]));
    }

    public function paymentFailed(Payment $p): void
    {
        if (! Cache::add("alerts:payment-failed:{$p->id}:".md5((string) $p->failure_code.$p->failure_message), true, now()->addDay())) {
            return;
        }
        $r = $p->reservation;
        if (! in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned], true)) {
            return; // a renter still at checkout just tries another card
        }
        $this->send(StaffPermission::TakePayments, Notification::make()->danger()->icon('heroicon-o-credit-card')
            ->title('Payment failed · '.Money::format($p->amount_cents))
            ->body("#{$r->number} · ".($p->failure_message ?? 'The card was declined.'))
            ->actions([$this->open($r)]));
    }

    /** Hourly: holds on cars still out that end within 48 hours. Each deposit is told once. */
    public function depositsExpiring(): int
    {
        $sent = 0;
        $deposits = Deposit::whereIn('status', [DepositStatus::Held, DepositStatus::Renewing])->whereBetween('expires_at', [now(), now()->addHours(48)])
            ->whereHas('reservation', fn ($q) => $q->where('status', ReservationStatus::CheckedOut))->with('reservation')->get();
        foreach ($deposits as $d) {
            if (! Cache::add("alerts:deposit-expiring:{$d->id}", true, now()->addDays(3))) {
                continue;
            }
            $this->send(StaffPermission::ManageDepositsAndRefunds, Notification::make()->warning()->icon('heroicon-o-clock')
                ->title("Deposit hold for #{$d->reservation->number} ends ".$d->expires_at?->diffForHumans())
                ->body('The car is still out. The hourly check renews it if the rules allow; otherwise decide on Payments & deposits.')
                ->actions([$this->open($d->reservation), Action::make('payments')->label('Payments & deposits')->url(PaymentResource::getUrl())->markAsRead()]));
            $sent++;
        }

        return $sent;
    }

    private function open(Reservation $r): Action
    {
        return Action::make('open')->label('Open booking')->url(ReservationResource::getUrl('view', ['record' => $r]))->markAsRead();
    }

    private function send(StaffPermission $permission, Notification $notification): void
    {
        if (! Permission::where('name', $permission->value)->exists()) {
            return; // roles not set up yet (fresh install): nobody to tell
        }
        /** @var Collection<int, User> $staff */
        $staff = User::permission($permission->value)->where('is_active', true)->get();
        if ($staff->isNotEmpty()) {
            $notification->sendToDatabase($staff);
        }
    }
}

<?php

namespace App\Observers;

use App\Enums\DepositStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Mail\CustomerEmail;
use App\Mail\DepositHoldPlaced;
use App\Mail\RefundIssued;
use App\Mail\TripComplete;
use App\Models\Deposit;
use App\Models\Refund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;

/**
 * Customer emails for money changes (spec I7): deposit hold placed, trip complete & deposit released,
 * refund issued. Watching the models means every route (staff buttons, Stripe webhooks, the hourly
 * deposit check) sends exactly one email when the status changes. Queued after the commit.
 */
final class MoneyEmailObserver
{
    public function updated(Model $model): void
    {
        if (! $model->wasChanged('status')) {
            return;
        }
        if ($model instanceof Deposit) {
            $this->deposit($model);
        }
        if ($model instanceof Refund && $model->status === RefundStatus::Succeeded) {
            $this->send($model->reservation->customer?->email, new RefundIssued($model->id));
        }
    }

    private function deposit(Deposit $deposit): void
    {
        $was = $deposit->getOriginal('status');
        $email = $deposit->reservation->customer?->email;
        // A renewed hold (rule 10) replaces the old one quietly: the renter was told when the first one went on.
        if ($deposit->status === DepositStatus::Held && ! in_array($was, [DepositStatus::Held, DepositStatus::Renewing], true) && $deposit->replaces_deposit_id === null) {
            $this->send($email, new DepositHoldPlaced($deposit->id));

            return;
        }
        $settled = in_array($deposit->status, [DepositStatus::Released, DepositStatus::Captured, DepositStatus::PartiallyCaptured], true);
        $afterTrip = in_array($deposit->reservation->status, [ReservationStatus::Returned, ReservationStatus::Closed], true);
        if ($settled && $afterTrip && $deposit->held_at !== null) {
            $this->send($email, new TripComplete($deposit->id));
        }
    }

    private function send(?string $email, CustomerEmail $mail): void
    {
        if ($email !== null && $email !== '') {
            Mail::to($email)->queue($mail->afterCommit());
        }
    }
}

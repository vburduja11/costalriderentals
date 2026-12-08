<?php

namespace App\Domain\Deposits\Actions;

use App\Domain\Deposits\DepositRules;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Enums\DepositStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Models\Deposit;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Hourly. Renews holds that would run out while the car is still out (rule 10 "place the hold
 * again"), releases deposits after a clean, paid return (rule 11), and notices holds Stripe let lapse.
 * With a rule not approved, the deposit is left for staff to decide on Payments & deposits.
 */
final class CheckDeposits
{
    public function __construct(
        private DepositRules $rules,
        private PlaceDepositHold $place,
        private SettleDeposit $settle,
        private SyncDeposit $sync,
        private PaymentGateway $gateway,
    ) {}

    /** @return array{renewed: int, released: int, expired: int} */
    public function run(): array
    {
        $done = ['renewed' => 0, 'released' => 0, 'expired' => 0];

        foreach (Deposit::with(['reservation', 'payment'])->where('status', DepositStatus::Held)->get() as $deposit) {
            $reservation = $deposit->reservation;

            if ($deposit->expires_at !== null && $deposit->expires_at->isPast() && $deposit->payment?->stripe_payment_intent_id !== null) {
                try {
                    $intent = $this->gateway->retrieveIntent($deposit->payment->stripe_payment_intent_id);
                    $deposit->payment->update(['status' => $intent->status]);
                    if ($this->sync->fromPayment($deposit->payment)?->status === DepositStatus::Expired) {
                        $done['expired']++;
                    }
                } catch (PaymentGatewayException $e) {
                    Log::warning('Could not check a deposit hold', ['deposit' => $deposit->id, 'why' => $e->getMessage()]);
                }

                continue;
            }

            $stillOut = in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true);
            if ($stillOut && $deposit->expires_at !== null && $deposit->expires_at->lessThan(now()->addDay())
                && $reservation->return_at->greaterThan($deposit->expires_at) && $this->rules->longRental() === 'renew_hold') {
                if ($this->renew($deposit)) {
                    $done['renewed']++;
                }

                continue;
            }

            if ($this->cleanReturn($deposit)) {
                $this->settle->release($deposit, null, 'Released automatically after a clean return.');
                $done['released']++;
            }
        }

        return $done;
    }

    private function renew(Deposit $old): bool
    {
        $old->update(['status' => DepositStatus::Renewing]);
        try {
            $new = $this->place->run($old->reservation, null, $old);
        } catch (ValidationException $e) {
            $old->update(['status' => DepositStatus::Held, 'note' => 'Could not renew: '.$e->getMessage()]);

            return false;
        }
        if ($new->status !== DepositStatus::Held) {
            $old->update(['status' => DepositStatus::Held, 'note' => 'The card declined the new hold.']);

            return false;
        }
        $old->update(['status' => DepositStatus::Held]);
        $this->settle->release($old, null, 'Replaced by a new hold (long rental).');

        return true;
    }

    /** Rule 11: back, nothing owed, no new damage, and the waiting time has passed. */
    private function cleanReturn(Deposit $deposit): bool
    {
        $hours = $this->rules->releaseAfterHours();
        $reservation = $deposit->reservation;
        if ($hours === null || ! in_array($reservation->status, [ReservationStatus::Returned, ReservationStatus::Closed], true) || $reservation->balance_cents > 0) {
            return false;
        }
        $return = $reservation->inspection(InspectionType::Return);
        if ($return === null || ! $return->isCompleted() || $return->completed_at === null || $return->newDamages()->isNotEmpty()) {
            return false;
        }

        return $return->completed_at->addHours($hours)->isPast();
    }
}

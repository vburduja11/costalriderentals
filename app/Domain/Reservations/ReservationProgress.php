<?php

namespace App\Domain\Reservations;

use App\Enums\DepositStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionType;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Driver;
use App\Models\Reservation;
use App\Support\Money;

/**
 * Figma "Reservation Workspace": the progress strip and the one "next step" a clerk should do.
 * Plain data; the screen turns `action` into a button.
 */
final class ReservationProgress
{
    public function __construct(private readonly Reservation $r) {}

    public static function for(Reservation $reservation): self
    {
        return new self($reservation->loadMissing(['drivers', 'agreements', 'inspections', 'deposits', 'refunds', 'customer', 'vehicle']));
    }

    public function isPaid(): bool
    {
        return $this->r->balance_cents <= 0 && $this->r->status !== ReservationStatus::PendingPayment;
    }

    public function driversApproved(): bool
    {
        return $this->r->drivers->isNotEmpty() && $this->r->drivers->every(fn (Driver $d) => $d->approval_status === DriverApprovalStatus::Approved);
    }

    public function agreementSigned(): bool
    {
        return (bool) $this->r->currentAgreement()?->isSigned();
    }

    public function isOut(): bool
    {
        return in_array($this->r->status, [ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed], true);
    }

    public function isBack(): bool
    {
        return in_array($this->r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true);
    }

    /** @return list<array{label: string, state: 'done'|'current'|'todo'}> */
    public function steps(): array
    {
        $done = [
            'Booked' => true,
            'Paid' => $this->isPaid(),
            'Driver approved' => $this->driversApproved() || $this->isOut(),
            'Agreement signed' => $this->agreementSigned() || $this->isOut(),
            'Car handed over' => $this->isOut(),
            'Returned' => $this->isBack(),
        ];
        $steps = [];
        $currentGiven = false;
        foreach ($done as $label => $isDone) {
            $state = $isDone ? 'done' : ($currentGiven ? 'todo' : 'current');
            $currentGiven = $currentGiven || ! $isDone;
            $steps[] = ['label' => $label, 'state' => $state];
        }
        if (in_array($this->r->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true)) {
            $steps = array_map(fn (array $s) => $s['state'] === 'current' ? ['label' => $s['label'], 'state' => 'todo'] : $s, $steps);
        }

        return $steps;
    }

    /**
     * @return array{action: string, title: string, body: string, tone: 'warning'|'info'|'success'|'danger'}
     */
    public function nextStep(): array
    {
        $r = $this->r;
        $name = $r->customer?->first_name ?: 'the renter';
        $pending = $r->drivers->first(fn (Driver $d) => $d->approval_status !== DriverApprovalStatus::Approved);
        $agreement = $r->currentAgreement();

        return match (true) {
            $r->status === ReservationStatus::PendingPayment => ['action' => 'pay-link', 'tone' => 'info',
                'title' => 'Waiting for the online payment',
                'body' => 'The car is held until '.($r->payment_expires_at?->tz((string) config('app.timezone'))->format('g:i A') ?? 'the payment window closes').'. Send a pay link if the renter needs it again.'],
            in_array($r->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true) => $this->afterCancel(),
            $r->status === ReservationStatus::Confirmed && $r->vehicle_id === null => ['action' => 'assign', 'tone' => 'warning',
                'title' => 'Assign a car', 'body' => "Pick which {$r->vehicleClass->name} {$name} gets. Only cars free for the whole trip are listed."],
            $r->status === ReservationStatus::Confirmed && $pending !== null => ['action' => 'driver', 'tone' => 'warning',
                'title' => "Check {$pending->first_name}'s driver's license",
                'body' => $pending->approval_status === DriverApprovalStatus::NeedsNewPhoto
                    ? 'We asked for a new photo. Check the license by hand at the counter if they bring it.'
                    : 'Compare the license photos (or the card in hand) with the booking, then approve.'],
            $r->status === ReservationStatus::Confirmed && $r->pickupBalanceBlock() !== null => ['action' => 'pay-link', 'tone' => 'warning',
                'title' => 'Balance '.Money::format($r->balance_cents).' due', 'body' => "{$name} must pay before the car goes out. Send a pay link, or open it on the iPad for them to pay now."],
            $r->status === ReservationStatus::Confirmed && ! $this->agreementSigned() => ['action' => 'sign', 'tone' => 'warning',
                'title' => "Have {$name} sign the rental agreement",
                'body' => ($agreement?->opened_at !== null ? 'They opened it but did not finish. ' : '').'Hand them the iPad to sign, then do the pickup inspection.'],
            $r->status === ReservationStatus::Confirmed => ['action' => 'check-out', 'tone' => 'success',
                'title' => 'Ready for pickup', 'body' => 'Paid, license approved and signed. Do the pickup inspection with the renter and hand over the keys.'],
            $r->status === ReservationStatus::CheckedOut => ['action' => 'check-in', 'tone' => $r->return_at->isPast() ? 'danger' : 'info',
                'title' => $r->return_at->isPast() ? 'Overdue: the car was due back '.$r->return_at->diffForHumans() : 'Out with the renter',
                'body' => 'When the car is back, do the return inspection to compare miles, fuel and damage.'],
            $this->depositToDecide() => ['action' => 'deposit', 'tone' => 'warning',
                'title' => 'Decide on the deposit', 'body' => 'The car is back. Keep part of the deposit for charges, or release it.'],
            $r->status === ReservationStatus::Returned && $r->balance_cents > 0 => ['action' => 'pay-link', 'tone' => 'warning',
                'title' => 'Collect return charges', 'body' => Money::format($r->balance_cents).' is still owed after the return.'],
            default => ['action' => 'none', 'tone' => 'success', 'title' => 'All done', 'body' => 'Nothing left to do on this booking.'],
        };
    }

    private function depositToDecide(): bool
    {
        return $this->isBack() && $this->r->deposits->contains(fn ($d) => $d->status === DepositStatus::Held);
    }

    /** @return array{action: string, title: string, body: string, tone: 'warning'|'info'|'success'|'danger'} */
    private function afterCancel(): array
    {
        if ($this->r->refunds->contains(fn ($f) => $f->status === RefundStatus::Pending)) {
            return ['action' => 'refunds', 'tone' => 'warning', 'title' => 'Send the refund', 'body' => 'A refund is waiting on Payments & deposits.'];
        }
        $paidBack = $this->r->paid_cents - $this->r->refunded_cents;

        return $paidBack > 0
            ? ['action' => 'refunds', 'tone' => 'warning', 'title' => 'Decide the refund', 'body' => Money::format($paidBack).' was paid and nothing is refunded yet. Refund on Payments & deposits, or keep it.']
            : ['action' => 'none', 'tone' => 'info', 'title' => $this->r->status->label(), 'body' => 'Nothing left to do on this booking.'];
    }

    public function pickupInspectionDone(): bool
    {
        return (bool) $this->r->inspection(InspectionType::Pickup)?->isCompleted();
    }
}

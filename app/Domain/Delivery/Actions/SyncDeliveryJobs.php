<?php

namespace App\Domain\Delivery\Actions;

use App\Enums\DeliveryJobKind;
use App\Enums\DeliveryJobStatus;
use App\Enums\ReservationStatus;
use App\Models\DeliveryJob;
use App\Models\Reservation;

/**
 * Keeps a booking's delivery and collection jobs in step with it: one job per address once it is
 * confirmed, moved when the dates change, done when the car goes out or comes back, cancelled
 * with the booking. Runs from the Reservation observer, so every screen gets the same result.
 */
final class SyncDeliveryJobs
{
    public function run(Reservation $reservation): void
    {
        foreach ([DeliveryJobKind::Delivery, DeliveryJobKind::Collection] as $kind) {
            $this->sync($reservation, $kind);
        }
    }

    private function sync(Reservation $r, DeliveryJobKind $kind): void
    {
        $delivery = $kind === DeliveryJobKind::Delivery;
        $address = $delivery ? $r->pickup_address : $r->return_address;
        $when = $delivery ? $r->pickup_at : $r->return_at;
        $job = DeliveryJob::where('reservation_id', $r->id)->where('kind', $kind)->first();
        $open = $job?->status === DeliveryJobStatus::ToDo;

        $finishedAt = match (true) {
            $delivery && in_array($r->status, [ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed], true) => $r->checked_out_at ?? now(),
            ! $delivery && in_array($r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true) => $r->checked_in_at ?? now(),
            default => null,
        };

        if (in_array($r->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true) || $address === null || $address === []) {
            if ($open) {
                $job->update(['status' => DeliveryJobStatus::Cancelled]);
            }

            return;
        }
        if ($r->status === ReservationStatus::PendingPayment) {
            return; // not ours to deliver until it is paid or confirmed by staff
        }
        if ($finishedAt !== null) {
            if ($open) {
                $job->update(['status' => DeliveryJobStatus::Done, 'completed_at' => $finishedAt, 'completed_by' => $delivery ? $r->checked_out_by : $r->checked_in_by]);
            }

            return;
        }

        $values = ['scheduled_at' => $when, 'address' => $address, 'zone_id' => $delivery ? $r->pickup_zone_id : $r->return_zone_id];
        if ($job === null) {
            DeliveryJob::create(['reservation_id' => $r->id, 'kind' => $kind, 'status' => DeliveryJobStatus::ToDo, ...$values]);
        } elseif ($open || $job->status === DeliveryJobStatus::Cancelled) {
            $job->update([...$values, 'status' => DeliveryJobStatus::ToDo]);
        }
    }
}

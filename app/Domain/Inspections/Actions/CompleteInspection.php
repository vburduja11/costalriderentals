<?php

namespace App\Domain\Inspections\Actions;

use App\Domain\Agreements\AgreementHash;
use App\Domain\Agreements\SignatureVault;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use App\Enums\VehicleStatus;
use App\Jobs\GenerateAgreementPdf;
use App\Jobs\GenerateInspectionPdf;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Step 5 "Finish inspection": the renter signs "I agree the car is in the condition shown",
 * the signed-in staff member is added as the dealer signature (paper page 3, item 43).
 *
 * Pickup: the car goes out (agreement must be signed and the driver approved first).
 * Return: the car is back and available; return charges are worked out for staff to add.
 */
final class CompleteInspection
{
    public const CONSENT = 'I agree the car is in the condition shown.';

    public function __construct(private SignatureVault $vault, private ScheduleInspection $schedule) {}

    public function run(Inspection $inspection, string $renterName, string $signatureDataUrl, User $staff, ?string $ip = null, ?string $userAgent = null): Inspection
    {
        if ($inspection->isCompleted()) {
            throw ValidationException::withMessages(['inspection' => 'This inspection is already finished.']);
        }
        if ($inspection->current_step < Inspection::STEPS) {
            throw ValidationException::withMessages(['inspection' => 'Finish the earlier steps first.']);
        }
        $renterName = trim($renterName);
        if (mb_strlen($renterName) < 2) {
            throw ValidationException::withMessages(['signerName' => 'Type the renter’s full name.']);
        }
        $reservation = $inspection->reservation;
        if ($inspection->type === InspectionType::Pickup) {
            if (! $reservation->currentAgreement()?->isSigned()) {
                throw ValidationException::withMessages(['inspection' => 'The rental agreement must be signed before the keys go out.']);
            }
            $primary = $reservation->drivers->first(fn (Driver $d) => $d->getRelationValue('pivot')?->getAttribute('role') === 'primary');
            if ($primary !== null && $primary->approval_status !== DriverApprovalStatus::Approved) {
                throw ValidationException::withMessages(['inspection' => 'Approve the driver’s license before the keys go out.']);
            }
        }
        $png = $this->vault->decode($signatureDataUrl);

        DB::transaction(function () use ($inspection, $reservation, $renterName, $png, $staff, $ip, $userAgent) {
            $inspection = Inspection::query()->lockForUpdate()->findOrFail($inspection->id);
            $hash = AgreementHash::of($this->summary($inspection), self::CONSENT);
            $common = ['channel' => SignatureChannel::IpadCounter, 'signed_at' => now(), 'ip' => $ip, 'user_agent' => $userAgent ? mb_substr($userAgent, 0, 250) : null,
                'device_label' => 'Counter iPad', 'document_hash' => $hash, 'consent_text' => self::CONSENT];
            $inspection->signatures()->create($common + ['role' => SignatureRole::Renter, 'kind' => 'full', 'signer_name' => $renterName,
                'customer_id' => $reservation->customer_id, 'image_path' => $this->vault->store($png)]);
            $inspection->signatures()->create($common + ['role' => SignatureRole::Staff, 'kind' => 'full', 'signer_name' => $staff->name, 'user_id' => $staff->id]);

            $inspection->update(['status' => InspectionStatus::Completed, 'completed_at' => now(), 'performed_by' => $staff->id]);

            $vehicle = $inspection->vehicle;
            if ($inspection->type === InspectionType::Pickup) {
                $reservation->update(['status' => ReservationStatus::CheckedOut, 'checked_out_at' => now()]);
                $vehicle?->update(['status' => VehicleStatus::Rented, 'odometer' => max((int) $vehicle->odometer, (int) $inspection->odometer)]);
                $this->schedule->run($reservation, InspectionType::Return);
            } else {
                $reservation->update(['status' => ReservationStatus::Returned, 'checked_in_at' => now()]);
                $vehicle?->update(['status' => VehicleStatus::Available, 'odometer' => max((int) $vehicle->odometer, (int) $inspection->odometer)]);
            }
            GenerateInspectionPdf::dispatch($inspection->id, $staff->id)->afterCommit();
            // The agreement PDF gets the handover page; the renter and the office get a copy.
            if (($agreement = $reservation->currentAgreement()) !== null && $agreement->isSigned()) {
                GenerateAgreementPdf::dispatch($agreement->id, $staff->id, $inspection->isReturn() ? 'return' : 'pickup')->afterCommit();
            }
        });

        return $inspection->refresh();
    }

    /** @return array<string, mixed> what was on screen when they signed */
    public function summary(Inspection $inspection): array
    {
        $inspection->loadMissing(['results.item', 'damages', 'photos']);

        return [
            'inspection' => $inspection->id, 'type' => $inspection->type->value, 'vehicle' => $inspection->vehicle_id,
            'odometer' => $inspection->odometer, 'fuel_eighths' => $inspection->fuel_eighths,
            'photos' => $inspection->photos->pluck('path')->sort()->values()->all(),
            'results' => $inspection->results->mapWithKeys(fn ($r) => [$r->item->key => [$r->result, $r->recondition_cents]])->all(),
            'damages' => $inspection->damages->map(fn ($d) => [$d->view, $d->x_pct, $d->y_pct, $d->type->value, $d->is_new])->all(),
        ];
    }
}

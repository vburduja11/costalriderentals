<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Drivers\LicenseVault;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Customer;
use App\Models\DeliveryJob;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Spec I8 "customer data request": the Owner exports what we hold on a customer, or anonymises them.
 * Anonymising removes the person (name, contact details, address, employer, insurance, license numbers,
 * date of birth, license photos) but keeps bookings, payments, invoices and signed agreements, which the
 * business must keep for tax and legal records (retention period: needs client approval).
 */
final class CustomerDataRequest
{
    private const OPEN = [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut];

    public function __construct(private LicenseVault $vault) {}

    /** @return array<string, mixed> */
    public function export(Customer $customer, User $owner): array
    {
        $this->authorize($owner);
        activity('privacy')->causedBy($owner)->performedOn($customer)->log('Exported customer data');

        $customer->loadMissing(['reservations.vehicleClass', 'reservations.payments', 'reservations.drivers']);
        $drivers = $customer->reservations->flatMap->drivers->unique('id')->values();

        return [
            'exported_at' => now()->toIso8601String(),
            'customer' => collect($customer->getAttributes())->except(['id', 'stripe_customer_id', 'deleted_at'])
                ->put('insurance_policy_number', $customer->insurance_policy_number)->all(),
            'drivers' => $drivers->map(fn (Driver $d) => [
                'name' => trim($d->first_name.' '.$d->last_name), 'email' => $d->email, 'date_of_birth' => $d->date_of_birth,
                'license_number' => $d->license_number, 'license_state' => $d->license_state, 'license_expires_on' => $d->license_expires_on?->toDateString(),
                'approval_status' => $d->approval_status->value, 'license_photos_on_file' => $d->licenseImages()->whereNull('purged_at')->count(),
            ])->all(),
            'bookings' => $customer->reservations->map(fn ($r) => [
                'number' => $r->number, 'status' => $r->status->value, 'car_type' => $r->vehicleClass->name,
                'pickup_at' => $r->pickup_at->toIso8601String(), 'return_at' => $r->return_at->toIso8601String(),
                'total' => $r->total_cents / 100, 'paid' => $r->paid_cents / 100,
                'payments' => $r->payments->map(fn ($p) => ['receipt' => $p->receipt_number, 'amount' => $p->captured_cents / 100, 'card' => $p->cardLabel(), 'paid_at' => $p->paid_at?->toIso8601String()])->all(),
            ])->all(),
            'note' => 'License photos are not included: they can be viewed at our office on request.',
        ];
    }

    public function anonymise(Customer $customer, User $owner): void
    {
        $this->authorize($owner);
        if ($customer->reservations()->whereIn('status', self::OPEN)->exists()) {
            throw ValidationException::withMessages(['customer' => 'This customer has a booking that is still open. Finish or cancel it first.']);
        }
        if ($customer->reservations()->where('balance_cents', '>', 0)->whereNotIn('status', [ReservationStatus::Cancelled, ReservationStatus::NoShow])->exists()) {
            throw ValidationException::withMessages(['customer' => 'This customer still owes money. Settle the balance first.']);
        }

        DB::transaction(function () use ($customer, $owner) {
            $drivers = Driver::where('customer_id', $customer->id)
                ->orWhereHas('reservations', fn ($q) => $q->where('customer_id', $customer->id))->get();
            foreach ($drivers as $driver) {
                foreach ($driver->licenseImages()->whereNull('purged_at')->get() as $image) {
                    $this->vault->purge($image);
                }
                $driver->forceFill(['first_name' => 'Removed', 'last_name' => 'driver', 'email' => null, 'license_number' => null,
                    'date_of_birth' => '1900-01-01', 'checklist' => null, 'rejection_reason' => null])->saveQuietly();
            }

            $customer->forceFill([
                'first_name' => 'Removed', 'last_name' => 'customer #'.$customer->id, 'email' => "removed-{$customer->id}@invalid.example",
                'phone' => null, 'address_line1' => null, 'address_line2' => null, 'city' => null, 'state' => null, 'zip' => null,
                'local_contact_name' => null, 'local_contact_phone' => null, 'employer' => null, 'employer_position' => null,
                'employer_address' => null, 'employer_phone' => null, 'referred_by' => null, 'insurance_company' => null,
                'insurance_agent' => null, 'insurance_phone' => null, 'insurance_policy_number' => null, 'notes' => null,
            ])->saveQuietly();
            $customer->reservations()->update(['customer_notes' => null, 'pickup_address' => null, 'return_address' => null]);
            DeliveryJob::whereIn('reservation_id', $customer->reservations()->pluck('id'))->update(['address' => json_encode(['line1' => 'Removed'])]);

            activity('privacy')->causedBy($owner)->performedOn($customer)->log('Anonymised customer (financial records kept)');
        });
    }

    private function authorize(User $user): void
    {
        if (! $user->hasRole(StaffRole::Owner->value)) {
            throw ValidationException::withMessages(['customer' => 'Only the owner can handle customer data requests.']);
        }
    }
}

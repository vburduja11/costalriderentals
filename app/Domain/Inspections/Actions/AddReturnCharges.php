<?php

namespace App\Domain\Inspections\Actions;

use App\Domain\Inspections\ReturnCharges;
use App\Enums\StaffPermission;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Add these charges" on the return compare: the priced lines go on the bill and the balance
 * due goes up. Charging the card or the deposit is phase 9. Runs once per return.
 */
final class AddReturnCharges
{
    public function __construct(private ReturnCharges $charges) {}

    public function setDamageCharge(InspectionDamage $damage, ?int $cents, User $staff): void
    {
        $this->authorize($staff);
        if ($damage->inspection->charges_added_at !== null) {
            throw ValidationException::withMessages(['charges' => 'Charges were already added to the bill.']);
        }
        $damage->update(['charge_cents' => $cents === null ? null : max(0, $cents)]);
    }

    public function run(Inspection $inspection, User $staff): int
    {
        $this->authorize($staff);
        if (! $inspection->isReturn() || ! $inspection->isCompleted()) {
            throw ValidationException::withMessages(['charges' => 'Finish the return inspection first.']);
        }
        if ($inspection->charges_added_at !== null) {
            throw ValidationException::withMessages(['charges' => 'These charges were already added.']);
        }
        $lines = array_values(array_filter($this->charges->for($inspection)['lines'], fn ($l) => (int) $l['amount_cents'] > 0));
        if ($lines === []) {
            throw ValidationException::withMessages(['charges' => 'There is nothing to charge.']);
        }

        return DB::transaction(function () use ($inspection, $lines) {
            $reservation = $inspection->reservation()->lockForUpdate()->firstOrFail();
            $sort = (int) $reservation->lines()->max('sort');
            $sum = 0;
            foreach ($lines as $line) {
                $reservation->lines()->create([
                    'kind' => $line['kind'], 'description' => "{$line['label']} · {$line['detail']}", 'quantity' => 1,
                    'unit_cents' => $line['amount_cents'], 'amount_cents' => $line['amount_cents'], 'taxable' => false, 'sort' => ++$sort,
                ]);
                $sum += (int) $line['amount_cents'];
            }
            $reservation->update(['total_cents' => $reservation->total_cents + $sum, 'balance_cents' => $reservation->balance_cents + $sum]);
            $inspection->update(['charges_added_at' => now()]);

            return $sum;
        });
    }

    private function authorize(User $staff): void
    {
        if (! $staff->can(StaffPermission::TakePayments->value)) {
            throw new AuthorizationException('You can not add charges.');
        }
    }
}

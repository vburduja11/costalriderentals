<?php

namespace App\Domain\Agreements\Actions;

use App\Enums\AgreementStatus;
use App\Enums\StaffPermission;
use App\Models\Agreement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Void and reissue (Manager or Owner). The voided agreement, its signatures and its PDF
 * stay as they were; the reservation gets the next version, ready to sign.
 */
final class VoidAgreement
{
    public function __construct(private PrepareAgreement $prepare) {}

    public function run(Agreement $agreement, User $staff, string $reason): Agreement
    {
        if (! $staff->can(StaffPermission::VoidAgreements->value)) {
            throw new AuthorizationException;
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Say why the agreement is being voided.']);
        }

        return DB::transaction(function () use ($agreement, $staff, $reason) {
            $locked = Agreement::query()->whereKey($agreement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === AgreementStatus::Voided) {
                throw new LogicException('This agreement is already voided.');
            }
            $locked->update([
                'status' => AgreementStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $staff->id,
                'void_reason' => trim($reason),
            ]);

            return $this->prepare->run($locked->reservation, $staff);
        });
    }
}

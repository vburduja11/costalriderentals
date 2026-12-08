<?php

namespace App\Domain\Agreements\Actions;

use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use App\Enums\StaffPermission;
use App\Jobs\GenerateAgreementPdf;
use App\Models\Agreement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

/** The rental clerk's signature on an agreement the renter signed online, added at pickup. */
final class CountersignAgreement
{
    public function run(Agreement $agreement, User $staff, ?string $ip = null, ?string $userAgent = null): void
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException;
        }
        if (! $agreement->isSigned() || $agreement->content_hash === null) {
            throw new LogicException('The renter has not signed yet.');
        }
        if ($agreement->signature(SignatureRole::Staff) !== null) {
            throw new LogicException('A rental clerk already signed this agreement.');
        }

        $agreement->signatures()->create([
            'role' => SignatureRole::Staff, 'kind' => 'full', 'signer_name' => $staff->name, 'user_id' => $staff->id,
            'channel' => SignatureChannel::IpadCounter, 'signed_at' => now(), 'ip' => $ip, 'user_agent' => $userAgent,
            'document_hash' => $agreement->content_hash,
            'consent_text' => 'Rental clerk, signed in as '.$staff->email.'.',
        ]);
        activity()->performedOn($agreement)->causedBy($staff)->log('countersigned');
        GenerateAgreementPdf::dispatch($agreement->id, $staff->id)->afterCommit();
    }
}

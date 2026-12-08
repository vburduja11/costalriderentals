<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Settings\Policy;
use App\Enums\StaffPermission;
use App\Mail\AgreementReadyToSign;
use App\Models\Agreement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use LogicException;

/**
 * Emails the renter a signed link to sign online (spec I7 "Agreement ready to sign").
 * Policy 24 decides where renters sign: "At the counter" turns online signing off.
 * While the owner hasn't decided, staff may still send links (the screen shows the label).
 */
final class SendAgreementForSignature
{
    public function __construct(private Policy $policy) {}

    public function run(Agreement $agreement, User $staff): void
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException;
        }
        if (! self::onlineSigningAllowed($this->policy)) {
            throw new LogicException('Renters sign at the counter (Policy 24), so there is no online link to send.');
        }
        if (! $agreement->isOpen()) {
            throw new LogicException('This agreement is not waiting for a signature.');
        }
        $email = $agreement->reservation->customer->email ?? throw new LogicException('This booking has no email address.');

        $agreement->update(['sent_via' => 'email', 'sent_at' => now(), 'sent_by' => $staff->id]);
        Mail::to($email)->queue(new AgreementReadyToSign($agreement->id));
    }

    public static function onlineSigningAllowed(Policy $policy): bool
    {
        return $policy->value('booking.agreement_signing') !== 'at_counter';
    }

    /** Link valid until a day after pickup; the page refuses once signed or voided. */
    public static function link(Agreement $agreement): string
    {
        return URL::temporarySignedRoute('agreements.sign', $agreement->reservation->pickup_at->copy()->addDay(), ['agreement' => $agreement->public_id]);
    }
}

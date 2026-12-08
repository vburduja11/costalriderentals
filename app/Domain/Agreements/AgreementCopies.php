<?php

namespace App\Domain\Agreements;

use App\Mail\AgreementCopy;
use App\Models\Agreement;
use Illuminate\Support\Facades\Mail;

/**
 * Who gets the agreement PDF: the renter (their copy) and the office (the business email in
 * Settings › Business), once the car is handed over and again when it comes back.
 */
final class AgreementCopies
{
    public static function send(Agreement $agreement, string $stage): void
    {
        $agreement->loadMissing('reservation.customer');
        $renter = $agreement->reservation->customer?->email;
        if ($renter) {
            Mail::to($renter)->queue(new AgreementCopy($agreement->id, $stage));
        }
        $office = self::officeEmail();
        if ($office !== null) {
            Mail::to($office)->queue(new AgreementCopy($agreement->id, $stage, office: true));
        }
        activity()->performedOn($agreement)->withProperties(['stage' => $stage, 'renter' => (bool) $renter, 'office' => $office !== null])
            ->log('Agreement copies emailed');
    }

    public static function officeEmail(): ?string
    {
        $email = app(AgreementSnapshot::class)->business()['email'] ?? null;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}

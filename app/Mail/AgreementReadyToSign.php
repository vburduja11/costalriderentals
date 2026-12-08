<?php

namespace App\Mail;

use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Models\Agreement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Spec I7 "Agreement ready to sign": a signed link, valid until the day after pickup. */
class AgreementReadyToSign extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $agreementId) {}

    public function envelope(): Envelope
    {
        $agreement = Agreement::with('reservation')->findOrFail($this->agreementId);

        return new Envelope(subject: "Please sign your rental agreement — #{$agreement->reservation->number}");
    }

    public function content(): Content
    {
        $agreement = Agreement::with(['reservation.customer', 'reservation.vehicleClass'])->findOrFail($this->agreementId);

        return new Content(markdown: 'mail.agreement-ready', with: [
            'agreement' => $agreement,
            'reservation' => $agreement->reservation,
            'site' => config('site'),
            'url' => SendAgreementForSignature::link($agreement),
        ]);
    }
}

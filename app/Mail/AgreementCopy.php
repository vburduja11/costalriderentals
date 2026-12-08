<?php

namespace App\Mail;

use App\Domain\Documents\DocumentStore;
use App\Models\Agreement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The renter's copy of the signed agreement, as a PDF attachment. */
class AgreementCopy extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $agreementId) {}

    private function agreement(): Agreement
    {
        return Agreement::with(['reservation.customer', 'document'])->findOrFail($this->agreementId);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your rental agreement '.$this->agreement()->number);
    }

    public function content(): Content
    {
        $agreement = $this->agreement();

        return new Content(markdown: 'mail.agreement-copy', with: [
            'agreement' => $agreement,
            'reservation' => $agreement->reservation,
            'site' => config('site'),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $document = $this->agreement()->document;
        if ($document === null) {
            return [];
        }

        return [Attachment::fromData(fn () => app(DocumentStore::class)->read($document), $document->filename())->withMime('application/pdf')];
    }
}

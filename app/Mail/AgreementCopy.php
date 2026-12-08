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

/**
 * The signed agreement as a PDF attachment: the renter's copy, or the office copy.
 * $stage: null (sent by staff), 'pickup' (car handed over) or 'return' (final, with the return condition).
 */
class AgreementCopy extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $agreementId, public ?string $stage = null, public bool $office = false) {}

    private function agreement(): Agreement
    {
        return Agreement::with(['reservation.customer', 'reservation.vehicle', 'document'])->findOrFail($this->agreementId);
    }

    public function envelope(): Envelope
    {
        $a = $this->agreement();
        $when = match ($this->stage) {
            'pickup' => ' · car handed over',
            'return' => ' · final copy',
            default => '',
        };

        return new Envelope(subject: $this->office
            ? "Office copy: agreement {$a->number} · #{$a->reservation->number} · ".($a->reservation->customer?->fullName() ?? 'renter').$when
            : "Your rental agreement {$a->number}{$when}");
    }

    public function content(): Content
    {
        $agreement = $this->agreement();

        return new Content(markdown: 'mail.agreement-copy', with: [
            'agreement' => $agreement,
            'reservation' => $agreement->reservation,
            'site' => config('site'),
            'stage' => $this->stage,
            'office' => $this->office,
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

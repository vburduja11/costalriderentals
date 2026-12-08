<?php

namespace App\Mail;

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Documents\DocumentStore;
use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Figma "Email templates" (600 px, sent from the business's own mail server): dark header with the
 * booking number, eyebrow, heading, a details box, one button, the attached PDFs and the footer.
 * Every customer email has a plain-text twin and no tracking pixels. The X-CRR-Booking header lets the
 * email log tie each send to its booking (spec I7 "Emails" tab).
 */
abstract class CustomerEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    /** @var array<string, mixed>|null */
    private ?array $built = null;

    /**
     * subject, preheader, number, eyebrow, title, intro, rows (label, value, tag?, tone?), note, button [label, url],
     * aside, bullets, documents (Document list), closing.
     *
     * @return array<string, mixed>
     */
    abstract protected function details(): array;

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->built ??= $this->details() + ['rows' => [], 'bullets' => [], 'documents' => [], 'note' => null, 'button' => null, 'aside' => null, 'intro' => null, 'closing' => null, 'bulletsTitle' => null];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) $this->data()['subject']);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['X-CRR-Booking' => (string) $this->data()['number'], 'X-CRR-Email' => class_basename(static::class)]);
    }

    public function content(): Content
    {
        $business = app(AgreementSnapshot::class)->business();

        return new Content(view: 'mail.customer', text: 'mail.customer-text', with: ['m' => $this->data(), 'business' => $business]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        // Read through the store: a PDF whose file went missing is printed again rather than failing the send.
        return array_values(array_map(fn (Document $d) => Attachment::fromData(fn () => app(DocumentStore::class)->read($d), $d->filename())->withMime('application/pdf'),
            array_filter($this->data()['documents'])));
    }
}

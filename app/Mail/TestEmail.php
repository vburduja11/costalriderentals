<?php

namespace App\Mail;

use App\Domain\Agreements\AgreementSnapshot;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Settings › Business details "Send a test email": proves the SMTP settings work. */
class TestEmail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Test email from '.config('site.name'));
    }

    public function content(): Content
    {
        $m = ['subject' => 'Test email', 'preheader' => 'Your mail settings work.', 'number' => 'TEST', 'eyebrow' => 'Mail settings',
            'title' => 'Your mail server works', 'intro' => 'This test was sent from the admin at '.now()->setTimezone((string) config('app.timezone'))->format('M j, Y g:i A').'. Booking emails will go out the same way.',
            'rows' => [['Mail server', (string) config('mail.mailers.smtp.host')], ['From', (string) config('mail.from.address')]],
            'bullets' => [], 'documents' => [], 'note' => null, 'button' => null, 'aside' => null, 'closing' => null, 'bulletsTitle' => null];

        return new Content(view: 'mail.customer', text: 'mail.customer-text', with: ['m' => $m, 'business' => app(AgreementSnapshot::class)->business()]);
    }
}

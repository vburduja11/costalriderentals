<?php

namespace App\Mail;

use App\Models\Document;
use App\Models\Reservation;

/** A copy of one booking PDF, sent by staff from the booking workspace (Documents › Email to renter). */
class DocumentCopy extends CustomerEmail
{
    public function __construct(public int $documentId) {}

    protected function details(): array
    {
        $document = Document::with('reservation.customer')->findOrFail($this->documentId);
        $r = $document->reservation ?? Reservation::findOrFail($document->reservation_id);
        $label = $document->type->label();

        return [
            'subject' => "Your {$label} · #{$r->number}",
            'preheader' => "A copy of your {$label} is attached.",
            'number' => $r->number, 'eyebrow' => 'Your documents', 'title' => 'Here is your '.mb_strtolower($label),
            'intro' => 'Hi '.($r->customer->first_name ?? 'there').', as asked, we have attached a copy for reservation #'.$r->number.'.',
            'rows' => [['Document', $label.($document->number ? ' · '.$document->number : '')], ['Reservation', '#'.$r->number]],
            'documents' => [$document],
            'aside' => 'Questions? Call or text '.config('site.phone'),
        ];
    }
}

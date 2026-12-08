<?php

namespace App\Mail;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Manage\BookingAccess;
use App\Enums\DocumentType;
use App\Models\Payment;
use App\Support\Money;

/** Figma Email 2 "Payment receipt": any payment after the booking one (balance, extension, extra charges), with the invoice PDF. */
class PaymentReceipt extends CustomerEmail
{
    public function __construct(public int $paymentId) {}

    protected function details(): array
    {
        $p = Payment::with(['reservation.customer', 'reservation.vehicleClass', 'reservation.vehicle'])->findOrFail($this->paymentId);
        $r = $p->reservation;

        return [
            'subject' => 'Receipt: '.Money::format($p->captured_cents).' paid · #'.$r->number,
            'preheader' => 'Thanks, '.($r->customer->first_name ?? 'there').'. Your payment to '.config('site.name', 'Coastal Ride Rentals').' went through.',
            'number' => $r->number, 'eyebrow' => 'Payment receipt', 'title' => 'We got your payment',
            'intro' => 'This receipt is for your records. The full invoice is attached as a PDF.',
            'rows' => [
                ['Amount paid', Money::format($p->captured_cents), null, 'green'],
                ['Invoice', (string) $p->receipt_number],
                ['Date', $p->paid_at?->copy()->setTimezone((string) config('app.timezone'))->format('D, M j, Y · g:i A') ?? '—'],
                $p->isCash() ? ['Paid', 'In cash at the counter'] : ['Card', $p->cardLabel() ?? 'Card'],
                ['For', $p->purpose->label().' · '.($r->vehicle?->title() ?? $r->vehicleClass->name).' · '.$r->pickup_at->format('M j').'–'.$r->return_at->format('M j, Y')],
                ['Still to pay', Money::format($r->balance_cents)],
            ],
            'button' => ['Manage booking', app(BookingAccess::class)->link($r)],
            'documents' => [app(MoneyDocuments::class)->ensure(DocumentType::Receipt, $p)],
        ];
    }
}

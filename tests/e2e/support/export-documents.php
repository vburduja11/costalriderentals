<?php

/**
 * QA export: renders every PDF and every email from the seeded QA database into qa/pdfs and
 * qa/emails (html + txt + a JSON index). Run by the Playwright "documents" spec, or by hand:
 *   DB_DATABASE=coastal_ride_test php tests/e2e/support/export-documents.php
 * It refuses to run on any database whose name does not end in "_test".
 */

use App\Domain\Agreements\AgreementPdf;
use App\Domain\Documents\MoneyDocuments;
use App\Domain\Inspections\InspectionPdf;
use App\Enums\DocumentType;
use App\Enums\InspectionStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Mail;
use App\Models\Agreement;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail as Mailer;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (app()->isProduction() || ! str_ends_with($database, '_test')) {
    fwrite(STDERR, "Refusing to export from {$database}: use the *_test database.\n");
    exit(1);
}
config(['mail.default' => 'array', 'queue.default' => 'sync']);

$root = dirname(__DIR__, 3).'/qa';
@mkdir("$root/pdfs", 0755, true);
@mkdir("$root/emails", 0755, true);
array_map('unlink', glob("$root/pdfs/*.pdf") ?: []);
array_map('unlink', glob("$root/emails/*.{html,txt}", GLOB_BRACE) ?: []);

$pdfs = [];
$pdf = function (string $name, string $bytes, array $meta) use ($root, &$pdfs) {
    file_put_contents("$root/pdfs/$name.pdf", $bytes);
    $pdfs[] = ['file' => "$name.pdf", ...$meta];
};

// Rental agreements: a signed one (4 pages, handover page once the car is out) and one waiting to sign.
foreach (Agreement::with('reservation')->orderBy('id')->get() as $a) {
    $pdf("agreement-{$a->number}-{$a->status->value}", app(AgreementPdf::class)->render($a),
        ['type' => 'agreement', 'reservation' => $a->reservation->number, 'public_id' => $a->reservation->public_id]);
}
// Inspection reports (finished ones).
foreach (Inspection::with('reservation')->where('status', InspectionStatus::Completed)->get() as $i) {
    $pdf("inspection-{$i->reservation->number}-{$i->type->value}", app(InspectionPdf::class)->render($i),
        ['type' => 'inspection', 'reservation' => $i->reservation->number, 'public_id' => $i->reservation->public_id]);
}
$money = app(MoneyDocuments::class);
$doc = function (DocumentType $type, $owner, string $name, Reservation $r) use ($money, $pdf) {
    $pdf($name, $money->render($money->spec($type, $owner)), ['type' => $type->value, 'reservation' => $r->number, 'public_id' => $r->public_id]);
};
// Booking confirmations / invoices: paid, partly paid (card + cash), unpaid, delivery bookings.
foreach (Reservation::whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment, ReservationStatus::Closed])->get() as $r) {
    $doc(DocumentType::Confirmation, $r, "confirmation-{$r->number}", $r);
}
// Receipts: card and cash.
foreach (Payment::with('reservation')->where('status', PaymentStatus::Succeeded)->whereNotNull('receipt_number')->get() as $p) {
    $doc(DocumentType::Receipt, $p, "receipt-{$p->reservation->number}-{$p->method->value}-{$p->id}", $p->reservation);
}
foreach (Deposit::with('reservation')->get() as $d) {
    $doc(DocumentType::DepositHoldReceipt, $d, "deposit-hold-{$d->reservation->number}", $d->reservation);
    if ($d->settled_at) {
        $doc(DocumentType::DepositRelease, $d, "deposit-release-{$d->reservation->number}", $d->reservation);
        if ($d->captured_cents > 0) {
            $doc(DocumentType::AdditionalChargesInvoice, $d, "additional-charges-{$d->reservation->number}", $d->reservation);
        }
    }
}
foreach (Refund::with('reservation')->get() as $f) {
    $doc(DocumentType::RefundReceipt, $f, "refund-{$f->reservation->number}", $f->reservation);
}

// Emails: every mailable and the staff invitation, through the array mailer (nothing leaves the machine).
$confirmed = Reservation::where('status', ReservationStatus::Confirmed)->whereHas('payments', fn ($q) => $q->where('method', PaymentMethod::Card)->where('status', PaymentStatus::Succeeded))->firstOrFail();
$cancelled = Reservation::where('status', ReservationStatus::Cancelled)->firstOrFail();
$pending = Reservation::where('status', ReservationStatus::PendingPayment)->firstOrFail();
$signed = Agreement::whereNotNull('document_id')->orWhere('status', 'signed')->firstOrFail();
$toSign = Agreement::where('status', 'ready_to_sign')->firstOrFail();
$cardPayment = Payment::where('method', PaymentMethod::Card)->where('status', PaymentStatus::Succeeded)->firstOrFail();
$cashPayment = Payment::where('method', PaymentMethod::Cash)->firstOrFail();
$settled = Deposit::whereNotNull('settled_at')->firstOrFail();
$driver = Driver::whereHas('reservations')->firstOrFail();

$mails = [
    'booking-confirmed' => [new Mail\BookingConfirmed($confirmed->id, $confirmed->payments()->where('method', PaymentMethod::Card)->where('status', PaymentStatus::Succeeded)->value('id')), $confirmed],
    'booking-cancelled' => [new Mail\BookingCancelled($cancelled->id, 12500), $cancelled],
    'pay-link' => [new Mail\PayLink($pending->id), $pending],
    'payment-receipt-card' => [new Mail\PaymentReceipt($cardPayment->id), $cardPayment->reservation],
    'payment-receipt-cash' => [new Mail\PaymentReceipt($cashPayment->id), $cashPayment->reservation],
    'deposit-hold-placed' => [new Mail\DepositHoldPlaced(Deposit::where('status', 'held')->firstOrFail()->id), Deposit::where('status', 'held')->firstOrFail()->reservation],
    'trip-complete' => [new Mail\TripComplete($settled->id), $settled->reservation],
    'refund-issued' => [new Mail\RefundIssued(Refund::firstOrFail()->id), Refund::firstOrFail()->reservation],
    'pickup-reminder' => [new Mail\PickupReminder($confirmed->id), $confirmed],
    'agreement-ready-to-sign' => [new Mail\AgreementReadyToSign($toSign->id), $toSign->reservation],
    'agreement-copy' => [new Mail\AgreementCopy($signed->id), $signed->reservation],
    'driver-reviewed' => [new Mail\DriverReviewed($driver->id, $driver->reservations()->first()?->id), $driver->reservations()->first()],
    'manage-booking-code' => [new Mail\ManageBookingCode($confirmed->id, '482913', URL::temporarySignedRoute('manage.show', now()->addHour(), ['reservation' => $confirmed->public_id])), $confirmed],
    'contact-message' => [new Mail\ContactMessage('Jordan Sample', 'jordan.sample@example.com', '(850) 555-0100', 'Booking question', $confirmed->number, "Can I add a child seat?\nThanks!"), $confirmed],
    'business-rules-list' => [new Mail\BusinessRulesList, null],
    'test-email' => [new Mail\TestEmail, null],
];
$emails = [];
$save = function (string $name, Email $message, ?Reservation $r) use ($root, &$emails) {
    file_put_contents("$root/emails/$name.html", (string) $message->getHtmlBody());
    file_put_contents("$root/emails/$name.txt", (string) $message->getTextBody());
    $emails[] = ['name' => $name, 'subject' => $message->getSubject(), 'html' => "$name.html", 'text' => $message->getTextBody() ? "$name.txt" : null,
        'reservation' => $r?->number, 'public_id' => $r?->public_id];
};
foreach ($mails as $name => [$mailable, $r]) {
    Mailer::to('qa.inbox@example.com')->send($mailable);
    $save($name, Mailer::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage(), $r);
}
User::where('email', 'qa.staff@example.com')->firstOrFail()->notifyNow(new StaffInvitation('Quinn Owner'));
$save('staff-invitation', Mailer::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage(), null);

file_put_contents("$root/pdfs/index.json", json_encode($pdfs, JSON_PRETTY_PRINT));
file_put_contents("$root/emails/index.json", json_encode(['app_url' => config('app.url'), 'emails' => $emails], JSON_PRETTY_PRINT));
echo count($pdfs).' PDFs, '.count($emails)." emails\n";

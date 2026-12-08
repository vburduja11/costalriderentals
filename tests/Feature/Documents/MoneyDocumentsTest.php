<?php

use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Deposits\Actions\SettleDeposit;
use App\Domain\Documents\MoneyDocuments;
use App\Domain\Manage\Actions\StartManagePayment;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Refunds\Actions\SendRefund;
use App\Enums\DocumentType;
use App\Enums\RefundReason;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Http\Controllers\Site\CustomerDocumentController;
use App\Mail\BookingConfirmed;
use App\Mail\DepositHoldPlaced;
use App\Mail\PaymentReceipt;
use App\Mail\RefundIssued;
use App\Mail\TripComplete;
use App\Models\Document;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Spec I7 + Figma "Documents & PDFs" 03/04 and "Email templates". */
beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->reservation = paidWithSavedCard(confirmedBooking(siteFleet()));
    $this->payment = $this->reservation->payments()->sole();
    $this->payment->update(['receipt_number' => 'INV-2027-0900']);
    $this->docs = app(MoneyDocuments::class);
});

it('prints the reservation confirmation from the booking, with rules not yet approved tagged', function () {
    $spec = $this->docs->spec(DocumentType::Confirmation, $this->reservation);
    $html = $this->docs->html($spec);

    expect($spec['number'])->toBe($this->reservation->number)
        ->and($html)->toContain('Reservation confirmation')->toContain('You&#039;re booked')->toContain('See you on Friday, Jordan!')
        ->toContain('Minivan · Fri, Jun 11 → Mon, Jun 14, 2027 · 3 days')->toContain('PAID IN FULL')->toContain('$410.22')
        ->toContain('Price summary')->toContain('Balance due')->toContain('$0.00')
        ->toContain('Needs client approval')->toContain('A valid driver&#039;s license for every driver')
        ->not->toContain('$250.00'); // never invent the deposit amount
});

it('saves each PDF once on the private disk with its hash, and lists them for the booking', function () {
    $doc = $this->docs->ensure(DocumentType::Confirmation, $this->reservation);
    $again = $this->docs->ensure(DocumentType::Confirmation, $this->reservation);
    $receipt = $this->docs->ensure(DocumentType::Receipt, $this->payment);

    $bytes = Storage::disk('local')->get($doc->path);
    expect($again->id)->toBe($doc->id)
        ->and(str_starts_with((string) $bytes, '%PDF'))->toBeTrue()
        ->and($doc->sha256)->toBe(hash('sha256', (string) $bytes))
        ->and($doc->path)->toStartWith('documents/')
        ->and($receipt->filename())->toBe('INV-2027-0900.pdf')
        ->and($this->docs->forReservation($this->reservation)->pluck('id')->all())->toBe([$doc->id, $receipt->id]);
});

it('prints the invoice & receipt with the payment, and tags a missing seller tax ID', function () {
    $html = $this->docs->html($this->docs->spec(DocumentType::Receipt, $this->payment));

    expect($html)->toContain('Invoice &amp; receipt')->toContain('Thank you for your payment')->toContain('INV-2027-0900')
        ->toContain('Visa •••• 4242')->toContain('Stripe')->toContain('Seller tax ID')->toContain('Needs client approval')
        ->toContain('pi_••••••')->not->toContain((string) $this->payment->stripe_payment_intent_id);
});

it('emails the confirmation with the confirmation PDF, the invoice and a calendar file', function () {
    $mail = new BookingConfirmed($this->reservation->id, $this->payment->id);
    $html = $mail->render();

    expect($html)->toContain('Booking confirmed')->toContain('See you on Friday, Jordan!')->toContain('Manage booking')
        ->toContain('#'.$this->reservation->number)->toContain($this->reservation->number.'.pdf')->toContain('INV-2027-0900.pdf')
        ->and($mail->envelope()->subject)->toBe("You're booked! Minivan · Jun 11–14")
        ->and(collect($mail->attachments())->map(fn ($a) => $a->as)->all())->toBe([$this->reservation->number.'.pdf', 'INV-2027-0900.pdf', 'booking-'.$this->reservation->number.'.ics']);

    $ics = '';
    $mail->attachments()[2]->attachWith(fn () => null, function ($data) use (&$ics) {
        $ics = $data();
    });
    expect($ics)->toContain('BEGIN:VCALENDAR')->toContain('DTSTART:20270611T150000Z')->toContain('SUMMARY:Coastal Ride Rentals Pickup');
});

it('sends a receipt for a later payment, not a second confirmation', function () {
    $this->reservation->update(['paid_cents' => 10256, 'balance_cents' => 30766]);
    $session = app(StartManagePayment::class)->forBalance($this->reservation);
    $paid = app(RecordPayment::class)->fromIntent($this->gateway->pay((string) $session->payment->stripe_payment_intent_id));

    Mail::assertQueued(PaymentReceipt::class, fn (PaymentReceipt $m) => $m->paymentId === $paid?->id);
    Mail::assertNotQueued(BookingConfirmed::class);
    $html = (new PaymentReceipt((int) $paid?->id))->render();
    expect($html)->toContain('We got your payment')->toContain('$307.66')->toContain('Invoice')->toContain('.pdf');
});

it('emails the deposit hold receipt when the hold goes on the card', function () {
    $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);

    Mail::assertQueued(DepositHoldPlaced::class, fn ($m) => $m->depositId === $deposit->id);
    $html = $this->docs->html($this->docs->spec(DocumentType::DepositHoldReceipt, $deposit));
    expect($html)->toContain('Security deposit receipt')->toContain('Your deposit hold is in place')->toContain('ON HOLD')
        ->toContain('$250.00')->toContain('Needs client approval')->toContain('What the deposit can cover')
        ->and((new DepositHoldPlaced($deposit->id))->render())->toContain('Card hold · not a charge')->toContain('DEP-');
});

it('after the trip, emails what was kept with the charges invoice and the release notice', function () {
    $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
    $this->reservation->update(['status' => ReservationStatus::Returned, 'checked_in_at' => now(), 'total_cents' => 49022, 'balance_cents' => 8000]);
    $this->reservation->lines()->create(['kind' => 'fuel', 'description' => 'Refuel · 2/8 tank', 'quantity' => 1, 'unit_cents' => 3000, 'amount_cents' => 3000, 'taxable' => false, 'sort' => 90]);
    $this->reservation->lines()->create(['kind' => 'cleaning', 'description' => 'Cleaning · heavy sand', 'quantity' => 1, 'unit_cents' => 5000, 'amount_cents' => 5000, 'taxable' => false, 'sort' => 91]);
    Mail::fake();

    app(SettleDeposit::class)->keep($deposit->refresh(), 8000, $this->manager, 'Fuel and cleaning');

    Mail::assertQueued(TripComplete::class, 1);
    $mail = new TripComplete($deposit->id);
    $names = collect($mail->attachments())->map(fn ($a) => $a->as)->all();
    expect($mail->envelope()->subject)->toBe('Trip complete: $170.00 of your deposit released')
        ->and($names)->toContain('DEP-'.preg_replace('/\D/', '', $this->reservation->number).'-R.pdf')
        ->and(count($names))->toBe(2)
        ->and($mail->render())->toContain('Refuel · 2/8 tank')->toContain('−$50.00')->toContain('Released to your card')->toContain('$170.00');

    $charges = $this->docs->html($this->docs->spec(DocumentType::AdditionalChargesInvoice, $deposit->refresh()));
    $release = $this->docs->html($this->docs->spec(DocumentType::DepositRelease, $deposit));
    expect($charges)->toContain('Charges after your trip')->toContain('Cleaning · heavy sand')->toContain('Total additional charges')->toContain('$80.00')
        ->and($release)->toContain('We released your deposit')->toContain('Kept $80.00')->toContain('Released $170.00')->toContain('When will I see it?');
});

it('does not send "trip complete" when a hold is dropped because the booking was cancelled', function () {
    $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
    $this->reservation->update(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now()]);

    app(SettleDeposit::class)->release($deposit->refresh(), $this->manager);

    Mail::assertNotQueued(TripComplete::class);
});

it('emails the refund receipt once the refund is sent', function () {
    $refund = app(RequestRefund::class)->run($this->reservation, 15800, RefundReason::Goodwill, 'Late delivery', $this->manager)->first();
    Mail::assertNotQueued(RefundIssued::class);

    app(SendRefund::class)->run($refund, $this->manager);

    Mail::assertQueued(RefundIssued::class, 1);
    $html = $this->docs->html($this->docs->spec(DocumentType::RefundReceipt, $refund->refresh()));
    expect($html)->toContain('Refund receipt')->toContain('Your refund is on its way')->toContain('$158.00')->toContain('RF-')
        ->and((new RefundIssued($refund->id))->render())->toContain('Refund issued')->toContain('$158.00')->toContain('Book another trip');
});

it('lets the renter download their documents from Manage My Booking', function () {
    $doc = $this->docs->ensure(DocumentType::Confirmation, $this->reservation);

    $this->get(CustomerDocumentController::url($doc))->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(Document::count())->toBe(1);
});

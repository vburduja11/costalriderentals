<?php

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Payments\Actions\RecordCashPayment;
use App\Enums\DocumentType;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Inspections\InspectionResource;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\DocumentForController;
use App\Mail\DocumentCopy;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\StripeDashboard;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The booking workspace is the hub for everything about a rental (spec I4 "Reservation workspace":
 * Payments, Deposit, Inspections, Documents, Emails, Activity): each part lists its records and
 * links to the page or PDF behind it.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    config(['services.stripe.secret' => 'sk_test_example']);
    setPolicy(['money.cash_enabled' => true]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia O.']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Mike D.']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->travelTo($this->reservation->pickup_at->copy()->subHour());
    $this->inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_200, 8);
    $this->reservation->refresh();
    $this->card = $this->reservation->payments()->firstOrFail();
    $this->url = ReservationResource::getUrl('view', ['record' => $this->reservation]);
});

it('shows the booking number, status and balance due in the header', function () {
    $this->reservation->update(['balance_cents' => 12_345]);

    $this->actingAs($this->clerk)->get($this->url)->assertOk()
        ->assertSee('#'.$this->reservation->number)
        ->assertSee('$123.45 due');
});

it('offers the quick actions in the header when the booking allows them', function () {
    $this->reservation->update(['status' => ReservationStatus::Confirmed, 'balance_cents' => 5_000]);
    $this->actingAs($this->owner);

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionVisible('payHere')->assertActionVisible('payLink')->assertActionVisible('recordCash')
        ->assertActionVisible('refund')->assertActionVisible('cancel')
        ->assertSee(['Pay on this iPad', 'Send pay link', 'Record cash payment', 'Refund', 'Cancel booking']);
});

it('links the renter to the customer page and the car to the vehicle page', function () {
    $this->actingAs($this->clerk)->get($this->url)
        ->assertSee(CustomerResource::getUrl('view', ['record' => $this->reservation->customer]), false)
        ->assertSee(VehicleResource::getUrl('view', ['record' => $this->reservation->vehicle]), false);
});

it('lists every payment with method, card, who took it, when, its receipt and the Stripe link', function () {
    $this->reservation->update(['balance_cents' => 2_000]);
    $cash = app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 2_000, 'Two tens');
    $this->actingAs($this->owner);

    $page = $this->get($this->url)->assertOk();

    $page->assertSee(['Payments', 'Visa', '•••• 4242', 'Cash', '$20.00', 'Mike D.', 'Two tens'])
        ->assertSee(StripeDashboard::payment((string) $this->card->stripe_payment_intent_id), false)
        ->assertSee('https://dashboard.stripe.com/test/payments/'.$this->card->stripe_payment_intent_id, false)
        ->assertSee('/admin/document-for/receipt/'.$cash->id.'?', false);
});

it('makes a payment’s receipt the first time it is opened from the booking', function () {
    $this->actingAs($this->clerk);
    $link = DocumentForController::url(DocumentType::Receipt, $this->card);

    $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(Document::where('type', DocumentType::Receipt)->where('documentable_id', $this->card->id)->count())->toBe(1);
});

it('shows the inspections with photos, the report PDF and any damage', function () {
    $this->actingAs($this->clerk)->get($this->url)->assertOk()
        ->assertSee(InspectionResource::getUrl('view', ['record' => $this->inspection]), false)
        ->assertSee(strtok(DocumentController::url($this->inspection->document), '?').'?', false)
        ->assertSee('/admin/inspection-photos/'.$this->inspection->photos()->firstOrFail()->id, false)
        ->assertSee('No damage marked');
});

it('lists every PDF of the booking with View, Download, Email to renter and Regenerate', function () {
    $receipt = app(MoneyDocuments::class)->ensure(DocumentType::Receipt, $this->card);
    $this->actingAs($this->clerk);

    $page = $this->get($this->url)->assertOk();
    foreach ([$this->reservation->currentAgreement()->document, $this->inspection->document, $receipt] as $doc) {
        $page->assertSee($doc->type->label())->assertSee(strtok(DocumentController::url($doc, download: true), '?').'?', false);
    }

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->callAction('emailDocument', arguments: ['document' => $receipt->id])->assertHasNoActionErrors()
        ->callAction('regenerateDocument', arguments: ['document' => $receipt->id])->assertHasNoActionErrors();

    Mail::assertQueued(DocumentCopy::class, fn (DocumentCopy $m) => $m->hasTo($this->reservation->customer->email) && $m->documentId === $receipt->id);
    expect(Document::where('type', DocumentType::Receipt)->where('documentable_id', $this->card->id)->max('version'))->toBe(2);
});

it('lists every email sent for the booking and shows its HTML when clicked', function () {
    $log = EmailLog::create(['reservation_id' => $this->reservation->id, 'mailable' => 'PaymentReceipt', 'to' => 'renter@example.com',
        'subject' => 'Payment received · #'.$this->reservation->number, 'status' => 'sent', 'html' => '<p>Thanks for your payment of <b>$410.22</b></p>']);
    $this->actingAs($this->clerk);

    $this->get($this->url)->assertSee('Payment received · #'.$this->reservation->number);

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->mountAction('emailPreview', arguments: ['email' => $log->id])
        ->assertMountedActionModalSee('Thanks for your payment of');
});

it('shows the activity log for the booking: changes, payments and notes, with who and when', function () {
    $this->reservation->update(['balance_cents' => 2_000]);
    app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 2_000, null);
    activity()->performedOn($this->reservation)->causedBy($this->owner)->log('Note added: renter asked for a child seat');
    $this->actingAs($this->owner);

    $this->get($this->url)->assertOk()
        ->assertSee(['Activity', 'Note added: renter asked for a child seat', 'Olivia O.', 'Mike D.']);
});

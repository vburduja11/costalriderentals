<?php

use App\Domain\Documents\DocumentStore;
use App\Domain\Documents\MoneyDocuments;
use App\Enums\DocumentType;
use App\Enums\InspectionType;
use App\Enums\StaffRole;
use App\Filament\Resources\Documents\DocumentResource;
use App\Filament\Resources\Documents\Pages\ListDocuments;
use App\Http\Controllers\Admin\DocumentController;
use App\Models\Document;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Every PDF of a booking (agreement, inspection reports, confirmation, receipts, deposit and refund
 * papers) is kept on the private disk, opened through the signed admin route by owner and staff, and
 * listed on the Documents page. A file that went missing is made again when it is opened.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->travelTo($this->reservation->pickup_at->copy()->subHour());
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_200, 8);
    $this->reservation->refresh();
    $docs = app(MoneyDocuments::class);
    $this->receipt = $docs->ensure(DocumentType::Receipt, $this->reservation->payments()->firstOrFail());
    $this->confirmation = $docs->ensure(DocumentType::Confirmation, $this->reservation);
    $this->agreementPdf = $this->reservation->currentAgreement()->document;
    $this->inspectionPdf = $this->reservation->inspections()->firstOrFail()->document;
});

it('ties every PDF to its booking', function () {
    foreach ([$this->receipt, $this->confirmation, $this->agreementPdf, $this->inspectionPdf] as $doc) {
        expect($doc)->not->toBeNull()
            ->and($doc->refresh()->reservation_id)->toBe($this->reservation->id, $doc->type->value);
    }
});

it('keeps PDFs on the private disk, never in a public folder', function () {
    foreach (Document::all() as $doc) {
        expect($doc->disk)->toBe(DocumentStore::DISK)
            ->and(config("filesystems.disks.{$doc->disk}.root"))->toBe(storage_path('app/private'))
            ->and($doc->path)->toStartWith('documents/');
    }
});

it('lets owner and counter staff open every PDF through the signed route', function (string $who) {
    $this->actingAs($this->{$who});
    foreach ([$this->receipt, $this->confirmation, $this->agreementPdf, $this->inspectionPdf] as $doc) {
        $this->get(DocumentController::url($doc))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(DocumentController::url($doc, download: true))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="'.$doc->filename().'"');
    }
})->with(['owner', 'clerk']);

it('refuses a PDF without a signed link or without a login', function () {
    $this->actingAs($this->clerk)->get('/admin/documents/'.$this->receipt->public_id)->assertForbidden();
    auth()->logout();
    $this->get(DocumentController::url($this->receipt))->assertForbidden();
});

it('makes a missing PDF again when it is opened', function (string $doc) {
    $document = $this->{$doc};
    Storage::disk('local')->delete($document->path);

    $res = $this->actingAs($this->clerk)->get(DocumentController::url($document))->assertOk();

    expect(substr((string) $res->getContent(), 0, 5))->toBe('%PDF-')
        ->and(Storage::disk('local')->exists($document->path))->toBeTrue()
        ->and($document->refresh()->sha256)->toBe(hash('sha256', Storage::disk('local')->get($document->path)));
})->with(['receipt', 'confirmation', 'agreementPdf', 'inspectionPdf']);

it('lists every PDF on the Documents page, with search by booking number and filters', function () {
    // A receipt from someone else's booking.
    Storage::disk('local')->put('documents/other.pdf', '%PDF-1.4 other');
    $other = Document::query()->create(['documentable_type' => (new Payment)->getMorphClass(), 'documentable_id' => 999999, 'type' => DocumentType::Receipt, 'number' => 'R-OTHER-1',
        'version' => 1, 'disk' => 'local', 'path' => 'documents/other.pdf', 'sha256' => hash('sha256', '%PDF-1.4 other'), 'size_bytes' => 14, 'generated_at' => now()]);
    $this->actingAs($this->clerk);

    $this->get(DocumentResource::getUrl())->assertOk()->assertSee(['Documents', '#'.$this->reservation->number, 'Rental agreement', 'Pickup inspection report', 'Payment receipt']);

    Livewire::test(ListDocuments::class)
        ->assertCanSeeTableRecords([$this->receipt, $this->agreementPdf, $this->inspectionPdf, $this->confirmation, $other])
        ->searchTable('#'.$this->reservation->number)
        ->assertCanSeeTableRecords([$this->receipt, $this->agreementPdf, $this->inspectionPdf, $this->confirmation])
        ->assertCanNotSeeTableRecords([$other]);

    Livewire::test(ListDocuments::class)
        ->filterTable('type', DocumentType::Agreement->value)
        ->assertCanSeeTableRecords([$this->agreementPdf])->assertCanNotSeeTableRecords([$this->receipt]);

    Livewire::test(ListDocuments::class)
        ->filterTable('customer', $this->reservation->customer_id)
        ->assertCanSeeTableRecords([$this->receipt])->assertCanNotSeeTableRecords([$other]);
});

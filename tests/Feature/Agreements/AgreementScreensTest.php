<?php

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Domain\Agreements\Actions\SignAgreement;
use App\Enums\AgreementStatus;
use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use App\Enums\StaffRole;
use App\Filament\Resources\Agreements\Pages\ListAgreements;
use App\Filament\Resources\Agreements\Pages\SignOnIpad;
use App\Filament\Resources\Agreements\Pages\ViewAgreement;
use App\Http\Controllers\Admin\DocumentController;
use App\Livewire\Site\SignAgreementOnline;
use App\Mail\AgreementCopy;
use App\Mail\AgreementReadyToSign;
use App\Models\Agreement;
use App\Models\Document;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->reservation = confirmedBooking(siteFleet());
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
});

it('lists agreements that need a signature, with stat tiles and tabs', function () {
    $this->actingAs($this->clerk)->get('/admin/agreements')
        ->assertOk()
        ->assertSee('Rental agreements')
        ->assertSee('Waiting for signature')
        ->assertSee('Signed at the counter')
        ->assertSee('Needs signature')
        ->assertSee('Sent, not opened')
        ->assertSee('Jordan Sample')
        ->assertSee('#'.$this->reservation->number)
        ->assertSee('Not sent');
});

it('opens every agreement tab', function (string $tab, bool $listed) {
    $this->actingAs($this->clerk);
    $page = Livewire::test(ListAgreements::class)->set('activeTab', $tab);

    $listed ? $page->assertCanSeeTableRecords([$this->agreement]) : $page->assertCanNotSeeTableRecords([$this->agreement]);
})->with([
    'needs signature' => ['needs', true],
    'signed' => ['signed', false],
    'sent, not opened' => ['unopened', false],
    'all' => ['all', true],
]);

it('finds an agreement by renter name or reservation number', function () {
    $this->actingAs($this->clerk);

    Livewire::test(ListAgreements::class)->searchTable('Sample')->assertCanSeeTableRecords([$this->agreement])
        ->searchTable('#'.$this->reservation->number)->assertCanSeeTableRecords([$this->agreement])
        ->searchTable('Nobody')->assertCanNotSeeTableRecords([$this->agreement]);
});

it('sends the link from the list', function () {
    $this->actingAs($this->clerk);
    Livewire::test(ListAgreements::class)
        ->callTableAction('send', $this->agreement)
        ->assertNotified();

    expect($this->agreement->refresh()->sent_at)->not->toBeNull();
    Mail::assertQueued(AgreementReadyToSign::class);
});

it('shows the agreement detail, the simple contract and every field', function () {
    $this->actingAs($this->clerk);
    $id = $this->agreement->id;

    $this->get("/admin/agreements/{$id}")->assertOk()
        ->assertSee('Agreement · Jordan Sample')
        ->assertSee('Where it stands')
        ->assertSee('Waiting for Jordan to sign')
        ->assertSee('Agreement created')
        ->assertSee('Sign on iPad now');

    $this->get("/admin/agreements/{$id}/contract")->assertOk()
        ->assertSee('Jordan’s rental agreement', false)
        ->assertSee('1. Renter')
        ->assertSee('5. Signatures')
        ->assertSee('Show every field from the paper form');

    $this->get("/admin/agreements/{$id}/every-field")->assertOk()
        ->assertSee('Rentor: Destiny Car Sales, Inc.')
        ->assertSee('Renter (Rentee)')
        ->assertSee('Terms the renter agrees to (paper page 2)')
        ->assertSee('ATTENTION LAW ENFORCEMENT')
        ->assertDontSee('Exact wording');
});

it('signs on the iPad, step by step', function () {
    $this->actingAs($this->clerk);

    $page = Livewire::test(SignOnIpad::class, ['record' => $this->agreement->id])
        ->assertSee('Hand the iPad to Jordan')
        ->assertSet('initials', 'JS')
        ->call('startTerms')
        ->assertSet('step', 2)
        ->call('toSignature')
        ->assertHasErrors('terms');

    foreach (range(1, 10) as $n) {
        $page->call('initial', $n);
    }
    $page->call('toSignature')->assertSet('step', 3);

    foreach (['ack_read_terms', 'ack_card_charges', 'ack_not_returned', 'ack_warnings'] as $key) {
        $page->set("acknowledged.{$key}", true);
    }
    $page->call('sign')->assertHasErrors('signature');

    $page->set('signature', signaturePng())->call('sign')
        ->assertHasNoErrors()
        ->assertSet('step', 4)
        ->assertSee('Signed. Thank you, Jordan!');

    $agreement = $this->agreement->refresh();
    expect($agreement->status)->toBe(AgreementStatus::Signed)
        ->and($agreement->signature(SignatureRole::Staff)->signer_name)->toBe('Sarah T.')
        ->and($agreement->document_id)->not->toBeNull();
});

it('lets the renter sign online from the signed link, and marks it opened', function () {
    $url = SendAgreementForSignature::link($this->agreement);

    $this->get($url)->assertOk()->assertSee('Hi Jordan, let’s sign your rental agreement', false);
    expect($this->agreement->refresh()->opened_at)->not->toBeNull()
        ->and($this->agreement->stage()['label'])->toBe('Opened, not signed');

    $page = Livewire::test(SignAgreementOnline::class, ['agreement' => $this->agreement])->call('startTerms');
    foreach (range(1, 10) as $n) {
        $page->call('initial', $n);
    }
    $page->call('toSignature');
    foreach (['ack_read_terms', 'ack_card_charges', 'ack_not_returned', 'ack_warnings'] as $key) {
        $page->set("acknowledged.{$key}", true);
    }
    $page->set('signature', signaturePng())->call('sign')->assertSet('step', 4);

    expect($this->agreement->refresh()->signed_channel)->toBe(SignatureChannel::Online);
});

it('refuses an unsigned, tampered or expired signing link', function () {
    $url = SendAgreementForSignature::link($this->agreement);

    $this->get(route('agreements.sign', $this->agreement->public_id))->assertForbidden();
    $this->get($url.'x')->assertForbidden();
    $this->travelTo($this->reservation->pickup_at->copy()->addDays(2));
    $this->get($url)->assertForbidden();
});

it('turns the online link off when the owner chose signing at the counter', function () {
    $url = SendAgreementForSignature::link($this->agreement);
    setPolicy(['booking.agreement_signing' => 'at_counter']);

    $this->get($url)->assertNotFound();
});

it('serves the signed PDF only through a signed link to staff with access', function () {
    app(SignAgreement::class)->run($this->agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    $document = Document::sole();
    $url = DocumentController::url($document);

    $this->get($url)->assertForbidden(); // not signed in
    $this->actingAs($this->clerk)->get(route('admin.document', $document->public_id))->assertForbidden(); // not signed
    $this->actingAs($this->clerk)->get($url)->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
});

it('emails the renter a copy with the PDF attached', function () {
    app(SignAgreement::class)->run($this->agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    $this->actingAs($this->clerk);

    Livewire::test(ViewAgreement::class, ['record' => $this->agreement->id])
        ->callAction('emailCopy')
        ->assertNotified();

    Mail::assertQueued(AgreementCopy::class, function (AgreementCopy $mail) {
        return $mail->hasTo($this->reservation->customer->email) && count($mail->attachments()) === 1;
    });
});

it('shows void and reissue to managers only', function () {
    app(SignAgreement::class)->run($this->agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    $manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();

    $this->actingAs($this->clerk);
    Livewire::test(ViewAgreement::class, ['record' => $this->agreement->id])->assertActionHidden('void');

    $this->actingAs($manager);
    Livewire::test(ViewAgreement::class, ['record' => $this->agreement->id])
        ->callAction('void', ['reason' => 'Wrong car on the agreement'])
        ->assertRedirect();

    expect(Agreement::where('status', AgreementStatus::ReadyToSign)->sole()->version)->toBe(2);
});

<?php

use App\Domain\Agreements\Actions\CountersignAgreement;
use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\Actions\VoidAgreement;
use App\Domain\Agreements\AgreementHash;
use App\Domain\Agreements\AgreementPdf;
use App\Domain\Agreements\DefaultTerms;
use App\Domain\Documents\DocumentNotReady;
use App\Enums\AgreementStatus;
use App\Enums\DocumentType;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use App\Enums\StaffRole;
use App\Mail\AgreementReadyToSign;
use App\Models\Agreement;
use App\Models\AgreementInitial;
use App\Models\AgreementTemplate;
use App\Models\Document;
use App\Models\Signature;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->reservation = confirmedBooking(siteFleet());
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Maria M.']);
});

it('installs the terms from the owner\'s paper agreement: 10 sections with summaries and full wording, waiting for approval', function () {
    $template = DefaultTerms::ensureActive();

    expect($template->terms())->toHaveCount(10)
        ->and(array_column($template->terms(), 'title'))->toBe([
            'Drivers', 'Prohibited use', 'Return of vehicle', 'Amounts due', 'Vehicle insurance',
            'Indemnity', 'No agency', 'Repairs', 'Accidents', 'Credit charges',
        ])
        ->and(array_unique(array_column($template->terms(), 'pending')))->toBe([false])
        ->and($template->version)->toBe('2026.2')
        ->and($template->terms()[0]['body'])->toContain('qualified licensed drivers at least 21 years of age')
        ->and(strlen($template->terms()[1]['summary']))->toBeLessThan(strlen($template->terms()[1]['body']))
        ->and($template->acknowledgements())->toHaveCount(4)
        ->and($template->isApproved())->toBeFalse();
});

it('prepares one agreement per booking, numbered from the reservation', function () {
    $prepare = app(PrepareAgreement::class);
    $a = $prepare->run($this->reservation, $this->clerk);
    $again = $prepare->run($this->reservation, $this->clerk);

    expect($again->id)->toBe($a->id)
        ->and($a->number)->toBe('RA-'.Str::after($this->reservation->number, '-'))
        ->and($a->version)->toBe(1)
        ->and($a->status)->toBe(AgreementStatus::ReadyToSign);
});

it('refuses an agreement for a booking that is not confirmed', function () {
    $this->reservation->update(['status' => ReservationStatus::Cancelled]);

    app(PrepareAgreement::class)->run($this->reservation);
})->throws(LogicException::class);

it('signs at the counter: 10 initials, 4 acknowledgements, renter and clerk, frozen and hashed', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);

    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    $agreement->refresh();

    expect($agreement->status)->toBe(AgreementStatus::Signed)
        ->and($agreement->signed_channel)->toBe(SignatureChannel::IpadCounter)
        ->and(AgreementInitial::where('agreement_id', $agreement->id)->count())->toBe(14)
        ->and($agreement->signature(SignatureRole::Renter)->signer_name)->toBe('Jordan Sample')
        ->and($agreement->signature(SignatureRole::Staff)->user_id)->toBe($this->clerk->id)
        ->and($agreement->data_snapshot['renter']['last_name'])->toBe('Sample');

    // The hash can be checked again from what was stored.
    $expected = AgreementHash::of($agreement->data_snapshot, $agreement->terms_snapshot);
    expect($agreement->content_hash)->toBe($expected)
        ->and($agreement->signatures->pluck('document_hash')->unique()->all())->toBe([$expected]);

    // The signature image is encrypted on the private disk, never a readable PNG.
    $path = $agreement->signature(SignatureRole::Renter)->image_path;
    expect($path)->toStartWith('signatures/')
        ->and(Storage::disk('local')->get($path))->not->toStartWith("\x89PNG");
});

it('keeps the signed agreement as it was when the booking changes later', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    $hash = $agreement->refresh()->content_hash;

    $this->reservation->customer->update(['last_name' => 'Changed', 'phone' => '(850) 555-9999']);

    $agreement->refresh();
    expect($agreement->data_snapshot['renter']['last_name'])->toBe('Sample')
        ->and($agreement->content_hash)->toBe($hash);
});

it('needs every initial, every acknowledgement and a real signature', function (array $overrides, string $field) {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    $capture = fullCapture();
    $overrides = array_map(fn ($v) => is_callable($v) ? $v($capture) : $v, $overrides);

    try {
        app(SignAgreement::class)->run($agreement, fullCapture($overrides), SignatureChannel::IpadCounter, $this->clerk);
        $this->fail('Signing should have been refused.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
    expect($agreement->refresh()->status)->toBe(AgreementStatus::ReadyToSign)
        ->and(Signature::count())->toBe(0);
})->with([
    'a term not initialed' => [['initialedAt' => fn ($c) => array_slice($c->initialedAt, 0, 9, true)], 'terms'],
    'an acknowledgement missing' => [['acknowledged' => fn ($c) => array_slice($c->acknowledged, 0, 3)], 'acknowledged'],
    'a blank signature pad' => [['imageDataUrl' => signaturePng(blank: true)], 'signature'],
    'not an image' => [['imageDataUrl' => 'data:image/png;base64,'.base64_encode('hello')], 'signature'],
    'no name' => [['signerName' => ' '], 'signerName'],
    'initials with digits' => [['initials' => 'J5'], 'initials'],
]);

it('can not be signed twice, and signatures can not be edited or deleted', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);

    expect(fn () => app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk))
        ->toThrow(LogicException::class);

    $signature = Signature::first();
    expect(fn () => $signature->update(['signer_name' => 'Someone else']))->toThrow(LogicException::class)
        ->and(fn () => $signature->delete())->toThrow(LogicException::class);
});

it('builds the signed 4-page PDF and keeps it with its hash', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);

    $document = Document::sole();
    $bytes = Storage::disk('local')->get($document->path);

    expect($agreement->refresh()->document_id)->toBe($document->id)
        ->and($document->type)->toBe(DocumentType::Agreement)
        ->and($document->number)->toBe($agreement->number)
        ->and($document->sha256)->toBe(hash('sha256', $bytes))
        ->and($bytes)->toStartWith('%PDF')
        ->and(preg_match_all('#/Type\s*/Page\b#', $bytes))->toBe(5); // details, 3 pages of the owner's full terms, sign-off
});

it('refuses a live PDF while values still need the owner, but prints a draft on staging', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);

    expect(app(AgreementPdf::class)->render($agreement))->toStartWith('%PDF');

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(AgreementPdf::class)->render($agreement))->toThrow(DocumentNotReady::class);
});

it('emails the renter a signed link to sign online', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);

    app(SendAgreementForSignature::class)->run($agreement, $this->clerk);

    expect($agreement->refresh()->sent_at)->not->toBeNull()
        ->and($agreement->sent_by)->toBe($this->clerk->id)
        ->and($agreement->stage()['label'])->toBe('Sent, not opened');
    Mail::assertQueued(AgreementReadyToSign::class, fn ($m) => $m->hasTo($this->reservation->customer->email));
});

it('does not send online links when the owner chose signing at the counter (Policy 24)', function () {
    setPolicy(['booking.agreement_signing' => 'at_counter']);
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);

    expect(fn () => app(SendAgreementForSignature::class)->run($agreement, $this->clerk))->toThrow(LogicException::class);
    Mail::assertNothingQueued();
});

it('lets the renter sign online, then the clerk countersigns at pickup', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);

    app(SignAgreement::class)->run($agreement, fullCapture(['deviceLabel' => null]), SignatureChannel::Online);
    $agreement->refresh();
    expect($agreement->isSigned())->toBeTrue()
        ->and($agreement->signature(SignatureRole::Staff))->toBeNull();

    app(CountersignAgreement::class)->run($agreement, $this->clerk);
    expect($agreement->refresh()->signature(SignatureRole::Staff)->signer_name)->toBe('Sarah T.')
        ->and(Document::count())->toBe(2); // regenerated with the clerk's signature
});

it('lets a manager void and reissue, keeping the old agreement and its signatures', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);

    expect(fn () => app(VoidAgreement::class)->run($agreement, $this->clerk, 'Wrong car on the agreement'))
        ->toThrow(AuthorizationException::class);

    $next = app(VoidAgreement::class)->run($agreement, $this->manager, 'Wrong car on the agreement');

    expect($agreement->refresh()->status)->toBe(AgreementStatus::Voided)
        ->and($agreement->voided_by)->toBe($this->manager->id)
        ->and($agreement->signatures)->toHaveCount(3)
        ->and($next->version)->toBe(2)
        ->and($next->number)->toBe($agreement->number.'-2')
        ->and($next->status)->toBe(AgreementStatus::ReadyToSign)
        ->and($this->reservation->currentAgreement()->id)->toBe($next->id);
});

it('logs what happened to an agreement without the renter’s details', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);

    $logged = Activity::where('subject_type', $agreement->getMorphClass())->where('subject_id', $agreement->id)->get();
    expect($logged)->not->toBeEmpty()
        ->and($logged->pluck('properties')->toJson())->not->toContain('Sample')
        ->not->toContain('renter');
});

it('never returns a voided agreement as the current one', function () {
    $agreement = app(PrepareAgreement::class)->run($this->reservation, $this->clerk);
    $agreement->update(['status' => AgreementStatus::Voided]);

    expect($this->reservation->currentAgreement())->toBeNull()
        ->and(Agreement::count())->toBe(1);
});

it('replaces an older unapproved default version, but never an approved template', function () {
    $old = AgreementTemplate::create(['version' => '2026.1', 'title' => 'Rental agreement', 'body' => DefaultTerms::body(), 'is_active' => true]);

    expect(DefaultTerms::ensureActive()->version)->toBe('2026.2')
        ->and($old->refresh()->is_active)->toBeFalse();

    AgreementTemplate::query()->update(['is_active' => false]);
    $old->update(['is_active' => true, 'approved_at' => now()]);
    expect(DefaultTerms::ensureActive()->id)->toBe($old->id);
});

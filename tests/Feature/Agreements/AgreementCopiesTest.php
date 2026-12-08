<?php

use App\Domain\Agreements\AgreementPdf;
use App\Enums\InspectionType;
use App\Enums\StaffRole;
use App\Mail\AgreementCopy;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    setPolicy(['business.email' => 'office@example.com']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->agreement = $this->reservation->currentAgreement();
});

it('adds the pickup photos, mileage and fuel to the agreement and emails the renter and the office', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_150, 8);

    $agreement = $this->agreement->refresh();
    expect($agreement->document)->not->toBeNull()
        ->and($agreement->document->version)->toBeGreaterThan(1);

    $data = app(AgreementPdf::class)->viewData($agreement);
    expect($data['handover'])->toHaveCount(1)
        ->and($data['handover'][0]['title'])->toBe('At pickup')
        ->and(collect($data['handover'][0]['photos'])->whereNotNull('src'))->toHaveCount(8);
    $html = view('pdf.agreement', $data)->render();
    expect($html)->toContain('Vehicle handover', '27,150 mi', 'Sarah T.');

    Mail::assertQueued(AgreementCopy::class, fn (AgreementCopy $m) => $m->hasTo($this->reservation->customer->email) && ! $m->office && $m->stage === 'pickup');
    Mail::assertQueued(AgreementCopy::class, fn (AgreementCopy $m) => $m->hasTo('office@example.com') && $m->office);
    $office = collect(Mail::queued(AgreementCopy::class))->first(fn ($m) => $m->office);
    expect($office->envelope()->subject)->toStartWith('Office copy: agreement '.$agreement->number)
        ->and($office->attachments())->toHaveCount(1);
});

it('sends a final copy with pickup and return after the car comes back', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_150, 8);
    runInspection($this->reservation->refresh(), InspectionType::Return, $this->clerk, 27_400, 6);

    $data = app(AgreementPdf::class)->viewData($this->agreement->refresh());
    expect(collect($data['handover'])->pluck('title')->all())->toBe(['At pickup', 'At return']);
    Mail::assertQueued(AgreementCopy::class, fn (AgreementCopy $m) => $m->stage === 'return' && ! $m->office);
    Mail::assertQueued(AgreementCopy::class, fn (AgreementCopy $m) => $m->stage === 'return' && $m->office);
});

it('works the queue every minute from cron, for hosting without a worker', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('queue:work --stop-when-empty');
});

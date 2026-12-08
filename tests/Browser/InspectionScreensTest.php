<?php

use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Inspections\Actions\RecordInspectionStep;
use App\Domain\Inspections\Actions\StartInspection;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Enums\StaffRole;
use App\Models\Customer;
use App\Models\Inspection;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/** Spec I9 / I10 phase 8: "iPad browser test: check-out and check-in" (iPad 1194 × 834). */
beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->clerk = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']);
    $this->actingAs($this->clerk);
    $this->priya = Customer::where('email', 'priya.n@example.com')->firstOrFail()->reservations()->firstOrFail();
});

/** Draws on the signature pad with pointer events, as a finger would. */
function drawSignature(): string
{
    return <<<'JS'
        (() => {
            const c = document.querySelector('[data-test="signature-pad"]');
            const b = c.getBoundingClientRect();
            const ev = (type, x, y) => c.dispatchEvent(new PointerEvent(type, { clientX: b.left + x, clientY: b.top + y, pointerId: 1, bubbles: true }));
            ev('pointerdown', 40, 110);
            for (let x = 40; x < 420; x += 8) ev('pointermove', x, 100 + Math.sin(x / 20) * 30);
            ev('pointerup', 420, 100);
        })()
        JS;
}

it('lists today’s inspections and one with damage to review', function () {
    // Demo pickups are at 1:30 PM; make Priya's due whatever the clock says when the suite runs.
    $this->priya->update(['pickup_at' => now()->subMinutes(10)]);
    visit('/admin/inspections')
        ->resize(1600, 1120)
        ->assertSee('Photos, mileage and fuel taken at every pickup and return.')
        ->assertSee('#'.$this->priya->number)
        ->assertSee('Due now')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase8-inspections')
        ->click('Damage to review')
        ->assertSee('New damage')
        ->screenshot(fullPage: true, filename: 'phase8-inspections-review');
});

it('checks a car out on the iPad: photos, miles and fuel, quick check, damage, sign', function () {
    // Counter work done before the inspection: license approved, agreement signed.
    $this->priya->drivers()->each(fn ($d) => $d->update(['approval_status' => DriverApprovalStatus::Approved]));
    app(SignAgreement::class)->run($this->priya->currentAgreement(), fullCapture(['signerName' => 'Priya Natarajan', 'initials' => 'PN']), SignatureChannel::IpadCounter, $this->clerk);
    $inspection = $this->priya->inspection(InspectionType::Pickup);

    $page = visit("/admin/inspections/{$inspection->id}/run")->resize(1194, 834)
        ->assertSee('Take 8 photos around the car')
        ->assertSee('Next: tap here')
        ->assertNoJavaScriptErrors();

    // The browser driver can not use the camera: the photos go in as the iPad would send them.
    $steps = app(RecordInspectionStep::class);
    foreach (array_slice(PhotoAngle::required(), 0, 6) as $angle) {
        $steps->addPhoto($inspection->refresh(), $angle, carPhotoBytes('#8fb3c9'));
    }
    $page = visit("/admin/inspections/{$inspection->id}/run")->resize(1194, 834)
        ->assertSee('6 of 8 photos done')
        ->screenshot(filename: 'phase8-ipad-1-photos');
    foreach ([PhotoAngle::InsideFront, PhotoAngle::InsideBack] as $angle) {
        $steps->addPhoto($inspection->refresh(), $angle, carPhotoBytes('#8fb3c9'));
    }
    $page = visit("/admin/inspections/{$inspection->id}/run")->resize(1194, 834)
        ->assertSee('8 of 8 photos done')
        ->click('@next')
        ->assertSee('Mileage and fuel')
        ->type('@odometer', '27845')
        ->click('@fuel-8')
        ->screenshot(filename: 'phase8-ipad-2-miles')
        ->click('@next')
        ->assertSee('Is everything working?')
        ->click('@all-good')
        ->assertSee('All good selected')
        ->screenshot(filename: 'phase8-ipad-3-check')
        ->click('@next')
        ->assertSee('Any new damage?')
        ->screenshot(filename: 'phase8-ipad-4-damage')
        ->click('@no-new-damage')
        ->assertSee('Hand the iPad to Priya')
        ->assertSee('27,845');
    $page->script(drawSignature());
    $page->screenshot(filename: 'phase8-ipad-5-sign')
        ->click('@finish')
        ->assertSee('Inspection finished')
        ->assertSee('Hand Priya the keys')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'phase8-ipad-6-done');

    expect($inspection->refresh()->status)->toBe(InspectionStatus::Completed)
        ->and($this->priya->refresh()->status)->toBe(ReservationStatus::CheckedOut);
});

it('checks the car back in: compare each photo with pickup, then the review', function () {
    $dana = Customer::where('email', 'dana.w@example.com')->firstOrFail();
    $done = Inspection::where('type', InspectionType::Return)->whereHas('reservation', fn ($q) => $q->where('customer_id', $dana->id))->firstOrFail();

    visit("/admin/inspections/{$done->id}")->resize(1600, 1176)
        ->assertSee('Return inspection · Dana Whitfield')
        ->assertSee('Pickup and return photos')
        ->assertSee('About 4 in. on the passenger door')
        ->assertSee('Return charges')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase8-return-review');

    // A fresh return: Priya's car comes back.
    $this->priya->drivers()->each(fn ($d) => $d->update(['approval_status' => DriverApprovalStatus::Approved]));
    app(SignAgreement::class)->run($this->priya->currentAgreement(), fullCapture(['signerName' => 'Priya Natarajan', 'initials' => 'PN']), SignatureChannel::IpadCounter, $this->clerk);
    runInspection($this->priya->refresh(), InspectionType::Pickup, $this->clerk, 27_845, 8);
    $return = $this->priya->refresh()->inspection(InspectionType::Return);
    $steps = app(RecordInspectionStep::class);
    $return = app(StartInspection::class)->run($this->priya, InspectionType::Return, $this->clerk);
    foreach (PhotoAngle::required() as $angle) {
        $steps->addPhoto($return->refresh(), $angle, carPhotoBytes($angle === PhotoAngle::PassengerSide ? '#6f8797' : '#8fb3c9'));
    }
    $steps->photosDone($return->refresh());
    $steps->milesAndFuel($return->refresh(), 28_100, 6);
    $steps->checks($return->refresh(), true);

    $page = visit("/admin/inspections/{$return->id}/run")->resize(1194, 834)
        ->assertSee('Does it look the same as at pickup?')
        ->assertSee('Front · photo 1 of 8.')
        ->screenshot(filename: 'phase8-ipad-return-compare');
    foreach (range(1, 8) as $n) {
        $page->click('@same');
        // Wait for the next angle before tapping again, as a person would.
        $n < 8 ? $page->assertSee('photo '.($n + 1).' of 8.') : $page->assertSee('Next: sign');
    }
    $page->assertSee('Next: sign')->click('@next')->assertSee('Hand the iPad to Priya');
    $page->script(drawSignature());
    $page->click('@finish')->assertSee('Inspection finished')->assertSee('Review the return')->assertNoJavaScriptErrors();

    expect($this->priya->refresh()->status)->toBe(ReservationStatus::Returned);
});

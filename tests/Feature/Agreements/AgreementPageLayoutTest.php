<?php

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\AgreementPdf;
use App\Domain\Booking\LineKind;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Enums\SignatureChannel;
use App\Enums\StaffRole;
use App\Models\Agreement;
use App\Models\User;
use App\Models\Vehicle;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
 * Figma "Documents & PDFs" 01: the agreement is 4 pages, and page 1 (details and charges)
 * is one sheet. A busy booking (delivery, collection, extras, an extra driver, full contact
 * details) must not push sections 2–7 onto a page of their own.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $reservation = confirmedBooking(siteFleet());
    $reservation->customer->update([
        'address_line1' => '12 Sample Lane', 'local_contact_name' => 'Casey Sample', 'local_contact_phone' => '(850) 555-0111',
        'employer' => 'Example Co.', 'employer_position' => 'Analyst', 'employer_address' => '1 Example Plaza, Fort Walton Beach', 'employer_phone' => '(850) 555-0122',
        'referred_by' => 'A friend', 'insurance_company' => 'Sample Mutual', 'insurance_policy_number' => 'POL-12346517', 'insurance_expires' => '2031-03-31',
    ]);
    foreach ([
        [LineKind::Addon, 'Booster seat', 2700], [LineKind::Addon, 'Beach chairs × 2', 2000],
        [LineKind::Delivery, 'Delivery · Destin–Fort Walton Beach Airport (VPS)', 3500],
        [LineKind::Collection, 'Collection · Hotel or resort (Zone 2)', 4000],
        [LineKind::AdditionalDriver, 'Additional driver · 3 days × $10.00', 3000],
    ] as $i => [$kind, $label, $cents]) {
        $reservation->lines()->create(['kind' => $kind, 'description' => $label, 'quantity' => 1, 'unit_cents' => $cents, 'amount_cents' => $cents, 'taxable' => true, 'sort' => 10 + $i]);
    }
    $clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    app(PrepareAgreement::class)->run($reservation, $clerk);
    $this->agreement = Agreement::sole();
    $this->clerk = $clerk;
});

it('keeps page 1 on one sheet for a busy booking: 4 pages in all', function () {
    $pdf = app(AgreementPdf::class)->render($this->agreement);

    expect(preg_match_all('#/Type\s*/Page[^s]#', $pdf))->toBe(4);
});

it('lists each extra and each extra driver once in the charges', function () {
    $html = view('pdf.agreement', app(AgreementPdf::class)->viewData($this->agreement))->render();
    $charges = str($html)->after('<table class="charges">')->before('</table>')->stripTags()->squish()->toString();

    expect(substr_count($charges, '$27.00'))->toBe(1)
        ->and($charges)->not->toContain('Extras $47.00')
        ->and(substr_count($charges, '$30.00'))->toBe(1);
});

it('shows the whole "Signed · Renter copy" chip inside the dark band', function () {
    app(SignAgreement::class)->run($this->agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    $html = view('pdf.agreement', app(AgreementPdf::class)->viewData($this->agreement->refresh()))->render();
    expect($html)->toContain('SIGNED · RENTER COPY');

    // Where dompdf lays out the chip and the band (points from the page edge).
    $boxes = [];
    $pdf = Pdf::loadHTML($html)->setPaper('letter');
    $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$boxes) {
        $n = $frame->get_node();
        if ($n instanceof DOMElement && ($n->getAttribute('class') === 'chip chip-teal' || $n->getAttribute('class') === 'facts')) {
            $boxes[$n->getAttribute('class')] ??= $frame->get_border_box();
        }
    }]]);
    $pdf->render();
    [$chipX, , $chipW] = $boxes['chip chip-teal'];
    [$bandX, , $bandW] = $boxes['facts'];

    expect($chipX + $chipW)->toBeLessThanOrEqual($bandX + $bandW - 4);
});

it('leaves out the local contact, employer and referral card when the renter gave none of it', function () {
    $this->agreement->reservation->customer->update([
        'local_contact_name' => null, 'local_contact_phone' => null, 'employer' => null, 'employer_position' => null,
        'employer_address' => null, 'employer_phone' => null, 'referred_by' => null,
    ]);
    app(PrepareAgreement::class)->run($this->agreement->reservation->refresh(), $this->clerk);
    $html = view('pdf.agreement', app(AgreementPdf::class)->viewData(Agreement::latest('id')->first()))->render();
    $page1 = str($html)->before('TERMS AND CONDITIONS')->toString();

    expect($page1)->not->toContain('Local contact, employer')
        ->and(preg_match_all('#<div class="no">(\d)</div>#', $page1, $m))->toBe(6)
        ->and($m[1])->toBe(['1', '2', '3', '4', '5', '6']); // numbered without a gap
});

it('still prints the card when the renter gave a local contact', function () {
    $html = view('pdf.agreement', app(AgreementPdf::class)->viewData($this->agreement))->render();

    expect($html)->toContain('Local contact, employer')->toContain('Casey Sample');
});

it('fits the vehicle handover (pickup and return photos, a new damage) on one page: 5 pages in all', function () {
    // The busy booking from beforeEach, made ready for pickup (as readyForPickup() does).
    $reservation = $this->agreement->reservation;
    $vehicle = Vehicle::query()->where('vehicle_class_id', $reservation->vehicle_class_id)->firstOrFail();
    $vehicle->update(['odometer' => 27_100]);
    $reservation->update(['vehicle_id' => $vehicle->id, 'paid_cents' => $reservation->total_cents, 'balance_cents' => 0]);
    $reservation->drivers()->each(fn ($d) => $d->update(['approval_status' => DriverApprovalStatus::Approved]));
    $agreement = app(PrepareAgreement::class)->run($reservation->refresh(), $this->clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $this->clerk);
    runInspection($reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    runInspection($reservation->refresh(), InspectionType::Return, $this->clerk, 28_045, 6, function ($steps, $inspection) {
        $steps->compare($inspection, PhotoAngle::Front, 'new_damage');
        foreach (array_slice(PhotoAngle::required(), 1) as $angle) {
            $steps->compare($inspection, $angle, 'same');
        }
        $steps->addDamage($inspection, 'front', 50, 70, 'scratch', 'About 4 in. on the bumper', carPhotoBytes('#333333'));
        $steps->damageDone($inspection, false);
    });
    $agreement = $reservation->refresh()->agreements()->latest('id')->firstOrFail();

    expect(preg_match_all('#/Type\s*/Page[^s]#', app(AgreementPdf::class)->render($agreement)))->toBe(5);
});

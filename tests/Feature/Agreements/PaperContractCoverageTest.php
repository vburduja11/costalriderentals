<?php

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\AgreementPdf;
use App\Domain\Agreements\AgreementSnapshot;
use App\Enums\SignatureChannel;
use App\Enums\StaffRole;
use App\Models\Agreement;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/*
 * Spec page "8. Paper contract coverage (43 items)" and I9: every item of the client's paper
 * agreement must print on the agreement PDF. Items 37–43 (page 3, vehicle inspection) print
 * on the inspection report and are covered with phase 8.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $fleet = siteFleet();
    $reservation = confirmedBooking($fleet);
    $vehicle = Vehicle::where('vehicle_class_id', $fleet['minivan']->id)->firstOrFail();
    $vehicle->update(['max_payload_lbs' => 1350]);
    $reservation->update(['vehicle_id' => $vehicle->id]);
    $reservation->customer->update([
        'address_line1' => '12 Sample Lane', 'local_contact_name' => 'Casey Sample', 'local_contact_phone' => '(850) 555-0111',
        'employer' => 'Example Co.', 'employer_position' => 'Analyst', 'employer_address' => '1 Example Plaza', 'employer_phone' => '(850) 555-0122',
        'referred_by' => 'A friend', 'insurance_company' => 'Sample Mutual', 'insurance_policy_number' => 'POL-12346517',
        'insurance_agent' => 'Pat Agent', 'insurance_phone' => '(800) 555-0110',
    ]);
    $reservation->drivers()->firstOrFail()->setLicenseNumber('s123-456-78-901-0'); // fictional
    $clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $agreement = app(PrepareAgreement::class)->run($reservation, $clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $clerk);

    $this->agreement = Agreement::sole();
    $this->html = view('pdf.agreement', app(AgreementPdf::class)->viewData($this->agreement))->render();
    $this->vehicle = $vehicle;
});

it('prints paper item :dataset on the agreement', function (array $needles) {
    $text = html_entity_decode(strip_tags($this->html), ENT_QUOTES | ENT_HTML5);
    foreach ($needles as $needle) {
        $needle = is_callable($needle) ? $needle($this) : $needle;
        expect(str_contains($text, $needle))->toBeTrue("Missing on the agreement: {$needle}");
    }
})->with([
    '1 rentor header' => [['Rentor: Destiny Car Sales, Inc.', '43 Beal Pkwy SE', '(850) 428-4206']],
    '2 no driver under (minimum age)' => [['No driver under', 'Needs client approval']],
    '3 renter name and home address' => [['First name', 'Jordan', 'Last name', 'Sample', 'Home address', '12 Sample Lane', 'City', 'ZIP', 'Home phone']],
    '4 license, DOB, verified' => [['Driver’s license #', 'License state', 'Expires', 'Date of birth', 'S123-456-78-901-0']],
    '5 local contact, employer, referral' => [['Casey Sample', 'Example Co.', 'Analyst', '1 Example Plaza', '(850) 555-0122', 'Referred by', 'A friend']],
    '6 renter insurance' => [['Sample Mutual', 'POL-12346517', 'Pat Agent', '(800) 555-0110']],
    '7 additional drivers or NONE' => [['Additional drivers', 'NONE', 'Fee for each extra driver']],
    '8 vehicle' => [[fn ($t) => $t->vehicle->unit_number, fn ($t) => $t->vehicle->vin, fn ($t) => $t->vehicle->plate, 'Year / make', 'Model / color', '1,350 lbs']],
    '9 date and time out, date due' => [['Date and time out', 'Date due (contract expires)']],
    '10 odometer and miles' => [['Odometer out', 'Odometer in', 'Miles driven', 'Miles allowed', 'Chargeable miles']],
    '11 fuel out' => [['Fuel out (E ¼ ½ ¾ F)', 'Fuel in']],
    '12 days × price per day' => [['3 days × $129.00 per day']],
    '13 government daily surcharge' => [['Government daily surcharge']],
    '14 fuel charge' => [['Rates do not include fuel', 'Fuel charge']],
    '15 sales tax' => [['Sales tax']],
    '16 subtotals, credits, other, total' => [['Subtotal', 'Less credits', 'Other charges', 'Total charges']],
    '17 deposit, balance, cash refund initials' => [['Less deposit', 'Balance due', 'Cash refund · renter initials']],
    '18 estimate note and maximum length' => [['are an estimate based on the period of time', 'maximum legal limit of 30 days', 'longest allowed']],
    '19 Florida insurance is primary' => [['Florida Note: The valid and collectible liability insurance and personal injury protection insurance', '324.021(7) and 627.736']],
    '21 warnings and acknowledgements' => [['Rentee has read both sides of this agreement', 'process a credit card voucher', 'prosecuted if the vehicle is not returned', 'Report all accidents immediately']],
    '22 credit card (last 4 only)' => [['Payment card', 'Visa', '•••• 4242']],
    '23 renter and clerk signatures' => [['Renter signature', 'Jordan Sample', 'Rental clerk signature', 'Sarah T.']],
    '24 extension' => [['Extension', 'Extend to', 'Extra deposit', 'Initials']],
    '25 checked out by, checked in by' => [['Checked out by', 'Checked in by']],
    '26 attention law enforcement' => [['ATTENTION LAW ENFORCEMENT: If this auto is stopped for any reason', 'consider this auto stolen']],
    '27 term 1 drivers' => [['1. Drivers', 'qualified licensed drivers at least 21 years of age']],
    '28 term 2 prohibited use' => [['2. Prohibited use', 'IN NO EVENT SHALL RENTEE SUBRENT']],
    '29 term 3 return of vehicle' => [['3. Return of vehicle']],
    '30 term 4 amounts due' => [['4. Amounts due', 'toll violations']],
    '31 term 5 vehicle insurance' => [['5. Vehicle insurance']],
    '32 term 6 indemnity' => [['6. Indemnity']],
    '33 term 7 no agency' => [['7. No agency']],
    '34 term 8 repairs' => [['8. Repairs']],
    '35 term 9 accidents' => [['9. Accidents']],
    '36 term 10 credit charges' => [['10. Credit charges']],
]);

it('leaves out the Maryland note (item 20): the business is Florida only', function () {
    expect(strtolower($this->html))->not->toContain('maryland');
});

it('initials every term and shows the signature record', function () {
    expect(substr_count($this->html, '<span class="v">JS</span>'))->toBe(10)
        ->and($this->html)->toContain($this->agreement->content_hash)
        ->toContain('data:image/png;base64,');
});

it('prints the full license number, birth date and policy number, as the paper form does', function () {
    $driver = $this->agreement->reservation->drivers->first();
    $driver->update(['date_of_birth' => '1990-04-02']);
    $data = app(AgreementSnapshot::class)->build($this->agreement->reservation->refresh(), $this->agreement->version);

    expect($data['renter'])->toMatchArray(['dob' => '04/02/1990', 'license' => 'S123-456-78-901-0'])
        ->and($data['insurance']['policy'])->toBe('POL-12346517')
        ->and($this->html)->toContain('S123-456-78-901-0')->toContain('POL-12346517');
});

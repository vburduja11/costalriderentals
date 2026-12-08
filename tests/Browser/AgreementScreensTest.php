<?php

use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Enums\AgreementStatus;
use App\Enums\StaffRole;
use App\Models\Agreement;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']));
    $this->agreementFor = fn (string $email) => Agreement::whereHas('reservation.customer', fn ($q) => $q->where('email', $email))->firstOrFail();
});

it('lists agreements with who still needs to sign', function () {
    visit('/admin/agreements')
        ->resize(1600, 1120)
        ->assertSee('Rental agreements')
        ->assertSee('Priya Natarajan')
        ->assertSee('Opened, not signed')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-agreements')
        ->click('Signed')
        ->assertSee('Dana Whitfield')
        ->screenshot(fullPage: true, filename: 'phase7-agreements-signed');
});

it('shows the agreement detail, the simple contract and every field', function () {
    $marcus = ($this->agreementFor)('marcus.lee@example.com');

    visit("/admin/agreements/{$marcus->id}")
        ->resize(1600, 1176)
        ->assertSee('Where it stands')
        ->assertSee('Waiting for Marcus to sign')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-agreement-detail');

    visit("/admin/agreements/{$marcus->id}/contract")
        ->resize(1600, 1120)
        ->assertSee('Show every field from the paper form')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-contract');

    visit("/admin/agreements/{$marcus->id}/every-field")
        ->resize(1600, 1120)
        ->assertSee('Renter (Rentee)')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-every-field');

    $dana = ($this->agreementFor)('dana.w@example.com');
    visit("/admin/agreements/{$dana->id}")
        ->resize(1600, 1176)
        ->assertSee('Signed by Dana Whitfield')
        ->screenshot(fullPage: true, filename: 'phase7-agreement-signed');
});

it('signs on the iPad: initials, acknowledgements and a drawn signature', function () {
    $priya = ($this->agreementFor)('priya.n@example.com');

    $page = visit("/admin/agreements/{$priya->id}/sign")
        ->resize(1194, 834)
        ->assertSee('Hand the iPad to Priya')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-ipad-1-hello')
        ->click('@next')
        ->assertSee('Read each rule and tap to initial');

    foreach (range(1, 10) as $n) {
        $page->click("@initial-{$n}");
    }
    $page->assertSee('10 of 10 initialed')
        ->screenshot(fullPage: true, filename: 'phase7-ipad-2-rules')
        ->click('@next')
        ->assertSee('Last step: agree and sign');

    foreach (['ack_read_terms', 'ack_card_charges', 'ack_not_returned', 'ack_warnings'] as $key) {
        $page->check("@{$key}");
    }
    // Draw a signature with the mouse on the pad.
    $page->script(<<<'JS'
        (() => {
            const c = document.querySelector('[data-test="signature-pad"]');
            const b = c.getBoundingClientRect();
            const ev = (type, x, y) => c.dispatchEvent(new PointerEvent(type, { clientX: b.left + x, clientY: b.top + y, pointerId: 1, bubbles: true }));
            ev('pointerdown', 40, 120);
            for (let x = 40; x < 420; x += 8) ev('pointermove', x, 110 + Math.sin(x / 20) * 30);
            ev('pointerup', 420, 110);
        })()
        JS);
    $page->screenshot(fullPage: true, filename: 'phase7-ipad-3-sign')
        ->click('@sign')
        ->assertSee('Signed. Thank you, Priya!')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-ipad-4-done');

    expect($priya->refresh()->status)->toBe(AgreementStatus::Signed);
});

it('opens the online signing page from the emailed link on a phone', function () {
    $marcus = ($this->agreementFor)('marcus.lee@example.com');

    visit(SendAgreementForSignature::link($marcus))
        ->resize(390, 844)
        ->assertSee('Hi Marcus')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase7-online-1');
});

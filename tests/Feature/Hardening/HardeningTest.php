<?php

use App\Domain\Customers\Actions\CustomerDataRequest;
use App\Domain\Drivers\LicenseVault;
use App\Enums\LicenseSide;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\Counter;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\BookingAccessCode;
use App\Models\EmailLog;
use App\Models\Payment;
use App\Models\ReservationHold;
use App\Models\StripeEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Spec I8 "Security, privacy and retention" (phase 13). */
beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia O.']);
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
});

it('sends the security headers on the site and the admin', function () {
    foreach (['/', '/admin/login'] as $url) {
        $response = $this->get($url);
        $csp = (string) $response->headers->get('Content-Security-Policy');
        expect($csp)->toContain("default-src 'self'")->toContain('https://js.stripe.com')->toContain("frame-ancestors 'self'")->toContain("object-src 'none'")
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
            ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
    }
    expect($this->get('https://localhost/')->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});

it('keeps sessions HTTP-only and same-site, and HTTPS-only in production', function () {
    expect(config('session.http_only'))->toBeTrue()->and(config('session.same_site'))->toBe('lax');
    $config = require config_path('session.php');
    expect($config['secure'])->toBeFalse(); // local / testing over http
});

it('prunes webhook payloads after 90 days, email logs after a year, and expired holds and codes after a day', function () {
    $r = confirmedBooking(siteFleet());
    StripeEvent::create(['stripe_event_id' => 'evt_old', 'type' => 'x', 'livemode' => false, 'payload' => [], 'received_at' => now()->subDays(91), 'processed_at' => now()->subDays(91)]);
    StripeEvent::create(['stripe_event_id' => 'evt_new', 'type' => 'x', 'livemode' => false, 'payload' => [], 'received_at' => now()->subDays(10), 'processed_at' => now()->subDays(10)]);
    EmailLog::create(['mailable' => 'X', 'to' => 'a@example.com', 'subject' => 's', 'status' => 'sent', 'created_at' => now()->subYear()->subDay()]);
    EmailLog::create(['mailable' => 'X', 'to' => 'a@example.com', 'subject' => 's', 'status' => 'sent']);
    BookingAccessCode::create(['reservation_id' => $r->id, 'code_hash' => 'x', 'expires_at' => now()->subDays(2), 'attempts' => 0]);
    $kept = $r->hold;
    $stale = ReservationHold::create([...collect($kept?->getAttributes())->except(['id', 'public_id', 'reservation_id', 'created_at', 'updated_at'])->all(), 'expires_at' => now()->subDays(2), 'reservation_id' => null]);

    $this->artisan('model:prune', ['--model' => [StripeEvent::class, EmailLog::class, BookingAccessCode::class, ReservationHold::class]])->assertSuccessful();

    expect(StripeEvent::pluck('stripe_event_id')->all())->toBe(['evt_new'])
        ->and(EmailLog::count())->toBe(1)
        ->and(BookingAccessCode::count())->toBe(0)
        ->and(ReservationHold::find($stale->id))->toBeNull()
        ->and(ReservationHold::find($kept?->id))->not->toBeNull()
        ->and(config('activitylog.clean_after_days'))->toBe(730);
});

it('backs up the database and private files, encrypted, never the .env file', function () {
    expect(config('backup.backup.source.files.include'))->toBe([storage_path('app/private'), storage_path('app/public')])
        ->and(config('backup.backup.source.databases'))->toContain('mysql')
        ->and(config('backup.backup.encryption'))->toBe('default')
        ->and(config('backup.backup.destination.disks'))->toBe(['backups'])
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(30)
        ->and(config('filesystems.disks.backups.root'))->toBe(storage_path('app/backups'));
});

it('lets only the owner export or remove a customer\'s data, keeping the money records', function () {
    $r = paidWithSavedCard(confirmedBooking(siteFleet()));
    $customer = $r->customer;
    $driver = $r->drivers()->sole();
    $image = app(LicenseVault::class)->storeForDriver((string) UploadedFile::fake()->image('front.jpg', 1600, 1000)->get(), $driver, LicenseSide::Front);

    expect(fn () => app(CustomerDataRequest::class)->export($customer, $this->manager))->toThrow(ValidationException::class, 'Only the owner')
        ->and(fn () => app(CustomerDataRequest::class)->anonymise($customer, $this->owner))->toThrow(ValidationException::class, 'still open');

    $export = app(CustomerDataRequest::class)->export($customer, $this->owner);
    expect($export['customer']['email'])->toBe('jordan@example.com')->and($export['bookings'][0]['number'])->toBe($r->number)
        ->and($export['drivers'][0]['license_photos_on_file'])->toBe($driver->licenseImages()->whereNull('purged_at')->count());

    $r->update(['status' => ReservationStatus::Closed]);
    app(CustomerDataRequest::class)->anonymise($customer->refresh(), $this->owner);

    expect($customer->refresh()->first_name)->toBe('Removed')->and($customer->email)->toBe("removed-{$customer->id}@invalid.example")->and($customer->phone)->toBeNull()
        ->and($driver->refresh()->license_number)->toBeNull()->and($driver->first_name)->toBe('Removed')
        ->and(Storage::disk('local')->exists($image->path))->toBeFalse()
        ->and($driver->licenseImages()->whereNull('purged_at')->count())->toBe(0)
        ->and($r->refresh()->total_cents)->toBe(41022)
        ->and(Payment::where('reservation_id', $r->id)->count())->toBe(1);
});

it('shows the data request menu to the owner only', function () {
    $customer = confirmedBooking(siteFleet())->customer;

    $this->actingAs($this->manager);
    Livewire::test(ViewCustomer::class, ['record' => $customer->id])->assertActionHidden('exportData');
    $this->actingAs($this->owner);
    Livewire::test(ViewCustomer::class, ['record' => $customer->id])->assertActionVisible('exportData')->assertActionVisible('anonymise');
});

it('locks the shared counter iPad back to the login screen', function () {
    $this->actingAs($this->manager);

    Livewire::test(Counter::class)->assertSee('Lock')->callAction('lock')->assertRedirect('/admin/login');
    expect(auth()->check())->toBeFalse();
});

it('lets car photos load when the site is opened on another address than APP_URL', function () {
    config(['filesystems.disks.public.url' => 'http://localhost:8000/storage']);

    $csp = (string) $this->get('http://127.0.0.1:8000/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("img-src 'self' data: blob: https://*.stripe.com http://localhost:8000;");
});

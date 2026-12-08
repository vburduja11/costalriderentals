<?php

use App\Domain\Drivers\Actions\ReviewDriver;
use App\Domain\Drivers\LicenseVault;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Enums\DriverApprovalStatus;
use App\Enums\LicenseSide;
use App\Enums\PaymentPlan;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Http\Controllers\Admin\LicenseImageController;
use App\Mail\DriverReviewed;
use App\Models\Driver;
use App\Models\LicenseImage;
use App\Models\LicenseImageView;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->fleet = siteFleet();
    $hold = readyToPay($this->fleet);
    app(LicenseVault::class)->storeForHold(licensePhoto(), $hold, 'renter', LicenseSide::Front);
    app(StartBookingPayment::class)->run($hold, PaymentPlan::Full);
    $this->reservation = Reservation::sole();
    $this->reservation->update(['status' => ReservationStatus::Confirmed]);
    $this->driver = Driver::sole();
    $this->image = LicenseImage::sole();
    $this->staff = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
});

function allChecks(): array
{
    return array_fill_keys(array_keys(Driver::CHECKS), true);
}

it('lists the customer as needing approval, with a banner', function () {
    $this->actingAs($this->staff)->get('/admin/customers')
        ->assertOk()
        ->assertSee('1 driver needs approval before pickup')
        ->assertSee('Jordan Sample')
        ->assertSee('Needs approval');
});

it('opens every customer tab', function (string $tab, bool $listed) {
    $this->actingAs($this->staff);
    $page = Livewire::test(ListCustomers::class)->set('activeTab', $tab);

    $customer = [$this->reservation->customer];
    $listed ? $page->assertCanSeeTableRecords($customer) : $page->assertCanNotSeeTableRecords($customer);
})->with([
    'all' => ['all', true],
    'needs approval' => ['approval', true],
    'renting now' => ['renting', false],
    'repeat renters' => ['repeat', false],
    'blocked' => ['blocked', false],
]);

it('shows the driver check with the license hidden until asked', function () {
    $this->actingAs($this->staff)->get('/admin/customers/'.$this->reservation->customer_id)
        ->assertOk()
        ->assertSee('Driver check')
        ->assertSee('License image hidden')
        ->assertSee('Show for 30 sec')
        ->assertDontSee(route('admin.license-image', $this->image), false);
});

it('lets staff approve a driver once every check is ticked, and emails the renter', function () {
    $this->actingAs($this->staff);
    $page = Livewire::test(ViewCustomer::class, ['record' => $this->reservation->customer_id]);

    $page->call('approve', $this->driver->id)->assertNotified();
    expect($this->driver->refresh()->approval_status)->toBe(DriverApprovalStatus::Pending);

    foreach (array_keys(Driver::CHECKS) as $key) {
        $page->set("checks.{$this->driver->id}.{$key}", true);
    }
    $page->call('approve', $this->driver->id);

    $driver = $this->driver->refresh();
    expect($driver->approval_status)->toBe(DriverApprovalStatus::Approved)
        ->and($driver->reviewed_by)->toBe($this->staff->id)
        ->and($driver->reviewed_at)->not->toBeNull()
        ->and($driver->checklist)->toEqual(allChecks());
    Mail::assertQueued(DriverReviewed::class, fn (DriverReviewed $m) => $m->hasTo('jordan@example.com'));
});

it('asks for a new photo or rejects with a reason the customer can read', function () {
    $this->actingAs($this->staff);
    Livewire::test(ViewCustomer::class, ['record' => $this->reservation->customer_id])
        ->callAction('askForNewPhoto', ['reason' => 'The photo is blurry, please retake it.'], ['driver' => $this->driver->id])
        ->assertHasNoActionErrors();

    expect($this->driver->refresh()->approval_status)->toBe(DriverApprovalStatus::NeedsNewPhoto)
        ->and($this->driver->rejection_reason)->toBe('The photo is blurry, please retake it.');

    app(ReviewDriver::class)->reject($this->driver, $this->staff, 'The license expires before the return date.');
    expect($this->driver->refresh()->approval_status)->toBe(DriverApprovalStatus::Rejected);
    Mail::assertQueued(DriverReviewed::class, 2);
});

it('logs every view of a license photo and never lets it be cached', function () {
    $this->actingAs($this->staff);
    $url = Livewire::test(ViewCustomer::class, ['record' => $this->reservation->customer_id])->instance()->reveal($this->image->id);

    $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(substr($response->getContent(), 0, 2))->toBe("\xFF\xD8");

    $this->get($url)->assertOk();
    expect(LicenseImageView::where('license_image_id', $this->image->id)->where('user_id', $this->staff->id)->count())->toBe(2);
});

it('expires the photo link after 30 seconds', function () {
    $this->actingAs($this->staff);
    $url = LicenseImageController::url($this->image);

    $this->travel(31)->seconds();
    $this->get($url)->assertForbidden();
    expect(LicenseImageView::count())->toBe(0);
});

it('denies staff without the approve-drivers permission, and guests', function () {
    Role::findByName(StaffRole::CounterStaff->value)->revokePermissionTo(StaffPermission::ApproveDrivers->value);
    $url = LicenseImageController::url($this->image);

    $this->get($url)->assertForbidden();
    $this->actingAs($this->staff->refresh())->get($url)->assertForbidden();
    expect(fn () => app(ReviewDriver::class)->approve($this->driver, $this->staff, allChecks()))
        ->toThrow(AuthorizationException::class);
    expect(LicenseImageView::count())->toBe(0)
        ->and($this->driver->refresh()->approval_status)->toBe(DriverApprovalStatus::Pending);
});

it('keeps license numbers and birth dates out of the activity log', function () {
    $this->driver->update(['license_number' => 'S123-456-78-901-0']);
    app(ReviewDriver::class)->approve($this->driver, $this->staff, allChecks());

    $log = json_encode(Activity::all()->toArray());
    expect($log)->not->toContain('S123')->not->toContain('1990-04-02')->toContain('approved');
});

it('deletes license photos after the retention period, keeping the review record', function () {
    $this->image->update(['purge_after' => now()->subMinute()]);
    $orphan = app(LicenseVault::class)->storeForHold(licensePhoto(), ownedHold($this->fleet['sedan']), 'renter', LicenseSide::Front);
    $orphan->update(['uploaded_at' => now()->subDays(8)]);
    setPolicy(['system.abandoned_license_upload_days' => 7]);

    $this->artisan('licenses:purge')->assertSuccessful();

    expect($this->image->refresh()->purged_at)->not->toBeNull()
        ->and(Storage::disk('local')->exists($this->image->path))->toBeFalse()
        ->and(LicenseImage::find($orphan->id))->toBeNull();
});

it('lets staff enter the license number and reveal it with the date of birth, logging each look', function () {
    $this->actingAs($this->staff);
    $page = Livewire::test(ViewCustomer::class, ['record' => $this->reservation->customer_id])
        ->assertSee(['License number', 'Not entered', 'Show for 30 sec'])
        ->assertDontSee('04/02/1990')
        ->call('saveLicenseNumber', $this->driver->id, 's123 456 78 901 0') // fictional
        ->assertNotified('License number saved');

    $driver = $this->driver->refresh();
    expect($driver->license_number)->toBe('S123 456 78 901 0')
        ->and($driver->license_number_hash)->toBe(Driver::licenseHash('S123 456 78 901 0'))
        ->and($driver->getRawOriginal('license_number'))->not->toContain('S123');

    expect($page->instance()->revealDetails($this->driver->id))->toBe(['dob' => 'Apr 2, 1990', 'license' => 'S123 456 78 901 0'])
        ->and(Activity::where('description', 'Viewed date of birth and license number')->where('causer_id', $this->staff->id)->count())->toBe(1)
        ->and(Activity::query()->pluck('properties')->implode(' '))->not->toContain('S123');

    $page->call('saveLicenseNumber', $this->driver->id, '<script>')->assertNotified('Use letters, numbers, spaces or dashes (4–25 characters).');
    expect($this->driver->refresh()->license_number)->toBe('S123 456 78 901 0');
});

it('hides the date of birth and license number from staff who cannot review drivers', function () {
    Role::findByName(StaffRole::CounterStaff->value)->revokePermissionTo(StaffPermission::ApproveDrivers->value);
    $this->actingAs($this->staff->fresh());

    Livewire::test(ViewCustomer::class, ['record' => $this->reservation->customer_id])
        ->assertDontSee('Show for 30 sec')
        ->call('revealDetails', $this->driver->id)->assertForbidden();
});

<?php

use App\Domain\Drivers\LicenseVault;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Enums\DriverApprovalStatus;
use App\Enums\LicenseSide;
use App\Enums\PaymentPlan;
use App\Livewire\Booking\DriversStep;
use App\Models\Driver;
use App\Models\LicenseImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->fleet = siteFleet();
    $this->hold = ownedHold($this->fleet['sedan']);
});

it('stores license photos encrypted on the private disk, under a random name', function () {
    Livewire::test(DriversStep::class, ['hold' => $this->hold])
        ->set('photos.renter.front', licensePhoto('jordan-sample-license.jpg'))
        ->assertHasNoErrors()
        ->assertSee('Front of license uploaded');

    $image = LicenseImage::sole();
    $raw = Storage::disk('local')->get($image->path);

    expect($image->path)->toStartWith('licenses/')->not->toContain('jordan')
        ->and($image->side)->toBe(LicenseSide::Front)
        ->and($image->slot)->toBe('renter')
        ->and($raw)->not->toContain('JFIF')                       // not a readable JPEG on disk
        ->and(app(LicenseVault::class)->read($image))->toStartWith("\xFF\xD8")   // decrypts to a JPEG
        ->and(collect(Storage::disk('public')->allFiles())->filter(fn ($f) => str_contains($f, 'licen'))->all())->toBe([])
        ->and(Storage::disk('local')->allFiles('livewire-tmp'))->toBe([]);   // the temporary upload is gone
});

it('strips photo metadata such as GPS when re-encoding', function () {
    $source = tempnam(sys_get_temp_dir(), 'lic').'.jpg';
    ImageManager::gd()->create(900, 600)->fill('#3a7')->save($source);
    // A JPEG with an EXIF segment carrying a fake GPS marker.
    $bytes = file_get_contents($source);
    $exif = "\xFF\xE1".pack('n', 2 + 6 + 17)."Exif\0\0".'GPSLatitude=30.40';
    file_put_contents($source, substr($bytes, 0, 2).$exif.substr($bytes, 2));

    $image = app(LicenseVault::class)->storeForHold(new UploadedFile($source, 'gps.jpg', 'image/jpeg', null, true), $this->hold, 'renter', LicenseSide::Front);

    expect(app(LicenseVault::class)->read($image))->not->toContain('GPSLatitude')->not->toContain('Exif');
});

it('replaces an earlier photo for the same side', function () {
    $page = Livewire::test(DriversStep::class, ['hold' => $this->hold])->set('photos.renter.front', licensePhoto());
    $first = LicenseImage::sole()->path;

    $page->set('photos.renter.front', licensePhoto());

    expect(LicenseImage::count())->toBe(1)
        ->and(Storage::disk('local')->exists($first))->toBeFalse();
});

it('refuses files that are not photos, and photos too small to read', function () {
    Livewire::test(DriversStep::class, ['hold' => $this->hold])
        ->set('photos.renter.front', UploadedFile::fake()->create('license.pdf', 200, 'application/pdf'))
        ->assertHasErrors(['photos.renter.front'])
        ->set('photos.renter.back', licensePhoto('tiny.jpg', 200, 120))
        ->assertHasErrors(['photos.renter.back'])
        ->assertSee('too small to read');

    expect(LicenseImage::count())->toBe(0);
});

it('needs the front for every driver, and the back for licenses from outside Florida', function () {
    $page = Livewire::test(DriversStep::class, ['hold' => $this->hold]);
    foreach (['full_name' => 'Jordan Sample', 'dob' => '1990-04-02', 'email' => 'jordan@example.com', 'phone' => '(850) 555-0100',
        'address_line1' => '1 Example St', 'city' => 'Destin', 'region' => 'Florida', 'zip' => '32541',
        'license_region' => 'Georgia', 'license_expires' => '2030-01-31', 'insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-123456-00', 'insurance_expires' => '2030-01-01'] as $k => $v) {
        $page->set("renter.{$k}", $v);
    }
    $page->set('consent', true)->set('ageConfirmed', true)
        ->call('save')
        ->assertHasErrors(['photos.renter.front', 'photos.renter.back'])
        ->set('photos.renter.front', licensePhoto())
        ->set('photos.renter.back', licensePhoto())
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('book.review', $this->hold));
});

it('keeps each additional driver’s photos with that driver, and drops them when the driver is removed', function () {
    $page = Livewire::test(DriversStep::class, ['hold' => $this->hold])->call('addDriver')->call('addDriver');
    [$a, $b] = array_column($page->get('drivers'), 'key');

    $page->set("photos.{$a}.front", licensePhoto())->set("photos.{$b}.front", licensePhoto())
        ->call('removeDriver', 0);

    expect(LicenseImage::pluck('slot')->all())->toBe([$b]);
});

it('ignores uploads for a driver that is not on the booking', function () {
    Livewire::test(DriversStep::class, ['hold' => $this->hold])->set('photos.zzzzzzzz.front', licensePhoto());

    expect(LicenseImage::count())->toBe(0);
});

it('turns the photos into pending drivers when the booking is created', function () {
    fakeGateway();
    $hold = readyToPay($this->fleet);
    app(LicenseVault::class)->storeForHold(licensePhoto(), $hold, 'renter', LicenseSide::Front);
    setPolicy(['drivers.license_image_retention_days' => 30]);

    app(StartBookingPayment::class)->run($hold, PaymentPlan::Full);

    $driver = Driver::sole();
    expect($driver->approval_status)->toBe(DriverApprovalStatus::Pending)
        ->and($driver->customer_id)->not->toBeNull()
        ->and($driver->reservations()->first()->pivot->role)->toBe('primary')
        ->and($driver->licenseImages)->toHaveCount(1)
        ->and($driver->licenseImages->first()->purge_after->toDateString())->toBe($hold->return_at->addDays(30)->toDateString())
        ->and(DB::table('drivers')->value('date_of_birth'))->not->toContain('19');
});

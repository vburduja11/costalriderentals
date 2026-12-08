<?php

use App\Enums\StaffRole;
use App\Enums\VehicleCostType;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Models\VehicleCost;
use App\Support\Images\WebpImage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $this->minivan = VehicleClass::factory()->create(['name' => 'Minivan', 'seats' => 8, 'daily_rate_cents' => 12900]);
    $this->suv = VehicleClass::factory()->create(['name' => 'SUV']);
});

it('shows the fleet as cards with the counts from Figma', function () {
    Vehicle::factory()->count(3)->for($this->minivan, 'vehicleClass')->create(['status' => VehicleStatus::Available]);
    Vehicle::factory()->count(2)->for($this->suv, 'vehicleClass')->create(['status' => VehicleStatus::Rented]);
    Vehicle::factory()->for($this->suv, 'vehicleClass')->create(['status' => VehicleStatus::Maintenance]);
    Vehicle::factory()->for($this->suv, 'vehicleClass')->create(['status' => VehicleStatus::Retired]);
    $this->actingAs($this->counter);

    Livewire::test(ListVehicles::class)
        ->assertSee('All 7 vehicles')
        ->assertSeeHtmlInOrder(['<span>3</span> Ready to rent', '<span>2</span> Out with renters', '<span>1</span> In the shop', '<span>0</span> Out of service'])
        ->assertCountTableRecords(7);
});

it('filters by status chip and by vehicle type chip', function () {
    $ready = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create(['status' => VehicleStatus::Available]);
    $shop = Vehicle::factory()->for($this->suv, 'vehicleClass')->create(['status' => VehicleStatus::Maintenance]);
    $this->actingAs($this->manager);

    Livewire::test(ListVehicles::class)
        ->set('activeTab', 'shop')
        ->assertCanSeeTableRecords([$shop])->assertCanNotSeeTableRecords([$ready])
        ->set('activeTab', 'class-'.$this->minivan->id)
        ->assertCanSeeTableRecords([$ready])->assertCanNotSeeTableRecords([$shop]);
});

it('finds a car by unit number or plate', function () {
    $a = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create(['unit_number' => 'CRR-208', 'plate' => 'QWE 123']);
    $b = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create(['unit_number' => 'CRR-300', 'plate' => 'ZZZ 999']);
    $this->actingAs($this->manager);

    Livewire::test(ListVehicles::class)
        ->searchTable('qwe')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
        ->searchTable('CRR-300')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
});

it('adds a vehicle with a valid VIN and a unique unit number', function () {
    $this->actingAs($this->manager);
    Vehicle::factory()->for($this->minivan, 'vehicleClass')->create(['unit_number' => 'CRR-208']);

    $base = [
        'vehicle_class_id' => $this->minivan->id, 'plate' => 'ABC 123', 'plate_state' => 'FL',
        'year' => 2024, 'make' => 'Toyota', 'model' => 'Sienna', 'color' => 'White', 'seats' => 8,
        'odometer' => 27845, 'status' => VehicleStatus::Available->value, 'fuel_type' => 'gasoline',
    ];

    Livewire::test(CreateVehicle::class)
        ->fillForm([...$base, 'unit_number' => 'CRR-208', 'vin' => 'SHORT'])
        ->call('create')
        ->assertHasFormErrors(['unit_number' => 'unique', 'vin']);

    Livewire::test(CreateVehicle::class)
        ->fillForm([...$base, 'unit_number' => 'CRR-209', 'vin' => '5TDYZ3DC1LS000001', 'daily_rate_override_cents' => '135.50'])
        ->call('create')
        ->assertHasNoFormErrors();

    $car = Vehicle::where('unit_number', 'CRR-209')->firstOrFail();
    expect($car->daily_rate_override_cents)->toBe(13550)
        ->and($car->dailyRateCents())->toBe(13550);
});

it('keeps counter staff to viewing the fleet', function () {
    $car = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create();

    $this->actingAs($this->counter)->get(VehicleResource::getUrl())->assertOk();
    $this->actingAs($this->counter)->get(VehicleResource::getUrl('view', ['record' => $car]))->assertOk();
    $this->actingAs($this->counter)->get(VehicleResource::getUrl('create'))->assertForbidden();
    $this->actingAs($this->counter)->get(VehicleResource::getUrl('edit', ['record' => $car]))->assertForbidden();

    Livewire::test(ViewVehicle::class, ['record' => $car->getRouteKey()])
        ->assertActionHidden('sendToShop')
        ->assertActionHidden('addServiceNote');
});

it('sends a car to the shop and brings it back', function () {
    $car = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create(['status' => VehicleStatus::Available]);
    $this->actingAs($this->manager);

    Livewire::test(ViewVehicle::class, ['record' => $car->getRouteKey()])
        ->callAction('sendToShop', ['reason' => 'Oil change'])
        ->assertNotified();

    expect($car->fresh()->status)->toBe(VehicleStatus::Maintenance)
        ->and($car->blocks()->first()?->reason)->toBe('Oil change');

    Livewire::test(ViewVehicle::class, ['record' => $car->getRouteKey()])
        ->assertActionHidden('sendToShop')
        ->callAction('backFromShop');

    expect($car->fresh()->status)->toBe(VehicleStatus::Available)
        ->and($car->blocks()->first()?->ends_at)->not->toBeNull();
});

it('adds a service note that counts as a cost', function () {
    $car = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create();
    $this->actingAs($this->manager);

    Livewire::test(ViewVehicle::class, ['record' => $car->getRouteKey()])
        ->callAction('addServiceNote', [
            'type' => VehicleCostType::Service->value, 'notes' => 'Oil change and tire rotation',
            'amount_cents' => '89.00', 'incurred_on' => '2026-11-20', 'odometer' => 25610,
        ])
        ->assertHasNoFormErrors();

    $cost = VehicleCost::firstOrFail();
    expect($cost->amount_cents)->toBe(8900)->and($cost->created_by)->toBe($this->manager->id);
});

it('shows the vehicle detail like Figma: right now, money and service', function () {
    $car = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create([
        'year' => 2024, 'make' => 'Toyota', 'model' => 'Sienna', 'color' => 'White', 'unit_number' => 'CRR-208', 'odometer' => 27845, 'seats' => 8,
    ]);
    VehicleCost::factory()->for($car)->create(['amount_cents' => 8900, 'incurred_on' => now()->startOfYear()->addDays(10), 'notes' => 'Oil change']);
    VehicleCost::factory()->for($car)->create(['amount_cents' => 50000, 'incurred_on' => now()->subYear()]);
    $this->actingAs($this->manager);

    Livewire::test(ViewVehicle::class, ['record' => $car->getRouteKey()])
        ->assertSee('2024 Toyota Sienna')
        ->assertSee('White minivan · Unit CRR-208 · 8 seats')
        ->assertSee(['Right now', '27,845 mi', '$129', 'Needs client approval'])
        ->assertSee(['Money from this car', 'Service costs · this year', '$89'])
        ->assertSee(['Service and damage', 'Oil change']);
});

it('stores car photos on the public disk and picks a main photo', function () {
    Storage::fake('public');
    $car = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create();
    $this->actingAs($this->manager);

    Repeater::fake();

    Livewire::test(EditVehicle::class, ['record' => $car->getRouteKey()])
        ->fillForm(['photos' => [['path' => [UploadedFile::fake()->image('front.jpg', 2400, 1600)], 'alt' => 'Front', 'is_primary' => true]]])
        ->call('save')
        ->assertHasNoFormErrors();

    $photo = $car->photos()->firstOrFail();
    Storage::disk('public')->assertExists($photo->path);
    expect($photo->path)->toEndWith('.webp')
        ->and(Storage::disk('public')->mimeType($photo->path))->toBe('image/webp')
        ->and(getimagesizefromstring(Storage::disk('public')->get($photo->path))[0])->toBe(WebpImage::MAX_WIDTH)
        ->and($car->fresh()->primaryPhotoUrl())->toContain($photo->path);
});

it('refuses a block that ends before it starts', function () {
    $car = Vehicle::factory()->for($this->minivan, 'vehicleClass')->create();
    $this->actingAs($this->manager);

    Livewire::test(ViewVehicle::class, ['record' => $car->getRouteKey()])
        ->callAction('blockDates', ['starts_at' => '2026-12-10 09:00', 'ends_at' => '2026-12-09 09:00', 'reason' => 'Detailing'])
        ->assertHasActionErrors(['ends_at']);
});

it('spells VIN in capitals in its error', function () {
    $this->actingAs($this->manager);

    $errors = Livewire::test(CreateVehicle::class)->fillForm(['vin' => ''])->call('create')->errors();

    expect($errors->first('data.vin'))->toBe('The VIN field is required.');
});

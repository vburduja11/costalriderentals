<?php

use App\Domain\Inspections\Actions\RecordInspectionStep;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Inspections\InspectionPhotos;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Inspections\Pages\ListInspections;
use App\Filament\Resources\Inspections\Pages\RunInspection;
use App\Filament\Resources\Inspections\Pages\ViewInspection;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->todo = app(ScheduleInspection::class)->run($this->reservation, InspectionType::Pickup);
    $this->actingAs($this->clerk);
});

it('lists inspections due today with a Start button', function () {
    $this->reservation->update(['pickup_at' => now()->addHours(2), 'return_at' => now()->addDays(3)]);

    $this->get('/admin/inspections')->assertOk()
        ->assertSee('Inspections')
        ->assertSee('Photos, mileage and fuel taken at every pickup and return.')
        ->assertSee('To do today')
        ->assertSee('Damage to review')
        ->assertSee('#'.$this->reservation->number)
        ->assertSee('0 of 8')
        ->assertSee('To do');

    Livewire::test(ListInspections::class)
        ->assertCanSeeTableRecords([$this->todo])
        ->assertTableActionVisible('start', $this->todo)
        ->assertTableActionHidden('open', $this->todo)
        ->searchTable('#'.$this->reservation->number)->assertCanSeeTableRecords([$this->todo])
        ->searchTable('Ferrari')->assertCanNotSeeTableRecords([$this->todo]);
});

it('opens every inspection tab', function (string $tab, bool $listed) {
    $this->reservation->update(['pickup_at' => now()->addHours(2)]);
    $page = Livewire::test(ListInspections::class)->set('activeTab', $tab);

    $listed ? $page->assertCanSeeTableRecords([$this->todo]) : $page->assertCanNotSeeTableRecords([$this->todo]);
})->with([
    'to do today' => ['today', true],
    'damage to review' => ['review', false],
    'pickup' => ['pickup', true],
    'return' => ['return', false],
    'all' => ['all', true],
]);

it('starts an inspection from the header button', function () {
    Livewire::test(ListInspections::class)
        ->callAction('startInspection', ['reservation' => $this->reservation->id])
        ->assertRedirect("/admin/inspections/{$this->todo->id}/run");
});

it('runs the pickup on the iPad, step by step, and resumes where it left off', function () {
    $page = Livewire::test(RunInspection::class, ['record' => $this->todo->id])
        ->assertSee('Take 8 photos around the car')
        ->assertSee('0 of 8 photos done')
        ->assertSee('Next: tap here');

    expect($this->todo->refresh()->status)->toBe(InspectionStatus::InProgress);

    $page->set('shotAngle', 'front')->set('shot', UploadedFile::fake()->image('front.jpg', 800, 520))
        ->assertHasNoErrors()->assertSee('1 of 8 photos done');
    $page->call('photosDone')->assertHasErrors('photos')->assertSet('step', 1);

    // The rest straight through the domain (the iPad camera does the same, one at a time).
    foreach (array_slice(PhotoAngle::required(), 1) as $angle) {
        app(RecordInspectionStep::class)->addPhoto($this->todo->refresh(), $angle, carPhotoBytes());
    }
    $page->call('photosDone')->assertHasNoErrors()->assertSet('step', 2)->assertSee('Mileage and fuel');

    // Close the iPad, open again: back on step 2.
    Livewire::test(RunInspection::class, ['record' => $this->todo->id])->assertSet('step', 2);

    $page->set('odometer', '27,845')->call('setFuel', 8)->call('milesDone')->assertHasNoErrors()->assertSet('step', 3)
        ->assertSee('Is everything working?')
        ->call('checksDone')->assertHasErrors('checks')
        ->call('chooseAllGood', false)->assertSee('Safety and mechanical checks')->assertSee('Seatbelts and interior safety')
        ->call('setIssue', 'floor_mats', 'fair')->set('issues.floor_mats.remarks', 'Worn')->set('issues.floor_mats.cost', '35')
        ->call('checksDone')->assertHasNoErrors()->assertSet('step', 4)
        ->assertSee('Any new damage?')
        ->call('placeDamage', 90, 50)->assertSee('Front · what is it?')
        ->set('damageType', 'chip')->set('damageNote', 'Windshield chip')
        ->call('saveDamage')->assertHasNoErrors()->assertSee('Marked now')
        ->call('damageDone', true)->assertSet('step', 5)
        ->assertSee('Hand the iPad to Jordan')
        ->assertSee('27,845')->assertSee('1 to fix')
        ->call('finish')->assertHasErrors('signature')
        ->set('signature', signaturePng())->call('finish')
        ->assertHasNoErrors()->assertSet('finished', true)->assertSee('Inspection finished')->assertSee('Hand Jordan the keys');

    $inspection = $this->todo->refresh();
    expect($inspection->status)->toBe(InspectionStatus::Completed)
        ->and($inspection->reconditioning_cents)->toBe(3500)
        ->and($inspection->damages->sole()->view)->toBe('front')
        ->and($this->reservation->refresh()->status)->toBe(ReservationStatus::CheckedOut);
});

it('compares the return photo by photo, then shows the review with charges', function () {
    runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    $return = $this->reservation->refresh()->inspection(InspectionType::Return);
    setPolicy(['trip.fuel_rule' => 'return_same_level', 'trip.refuel_fee_per_eighth' => 1000]);

    $page = Livewire::test(RunInspection::class, ['record' => $return->id]);
    foreach (PhotoAngle::required() as $angle) {
        app(RecordInspectionStep::class)->addPhoto($return->refresh(), $angle, carPhotoBytes());
    }
    $page->call('photosDone')->set('odometer', '28100')->call('setFuel', 6)->call('milesDone')
        ->call('chooseAllGood', true)->call('checksDone')
        ->assertSee('Does it look the same as at pickup?')->assertSee('Front · photo 1 of 8.')
        ->call('compare', 'same')->assertSee('Driver side · photo 2 of 8.')
        ->call('compare', 'new_damage')->assertSee('Mark the new damage')
        ->call('placeDamage', 50, 10)->set('damageType', 'scratch')->set('damageNote', 'Rear door scratch')->call('saveDamage')
        ->assertSee('1 new damage marked');
    foreach (range(2, 7) as $i) {
        $page->set('compareIndex', $i)->call('compare', 'same');
    }
    $page->assertSee('Next: sign')->call('damageDone')->assertSet('step', 5)
        ->set('signature', signaturePng())->call('finish')->assertSee('Review the return');

    $this->get("/admin/inspections/{$return->id}")->assertOk()
        ->assertSee('Return inspection · Jordan Sample')
        ->assertSee('Pickup and return photos')
        ->assertSee('255 mi driven')
        ->assertSee('Full → ¾')
        ->assertSee('Scratch · Rear door scratch · Left')
        ->assertSee('Refuel')
        ->assertSee('$20.00')
        ->assertSee('Renter at return');

    Livewire::test(ListInspections::class)->set('activeTab', 'review')->assertCanSeeTableRecords([$return->refresh()]);

    Livewire::test(ViewInspection::class, ['record' => $return->id])
        ->callAction('damageCharge', ['damage' => $return->damages->sole()->id, 'amount' => '180'])
        ->assertNotified()
        ->callAction('addCharges')
        ->assertNotified('$200.00 added to the bill');

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Returned);
    Livewire::test(ListInspections::class)->set('activeTab', 'review')->assertCanNotSeeTableRecords([$return->refresh()]);
});

it('shows a finished pickup with its photos and signatures', function () {
    $inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);

    $this->get("/admin/inspections/{$inspection->id}")->assertOk()
        ->assertSee('Pickup inspection · Jordan Sample')
        ->assertSee('27,845 mi')
        ->assertSee('✓ All good', false)
        ->assertSee('No damage marked.')
        ->assertSee('Renter at pickup')
        ->assertSee('Sarah T.')
        ->assertDontSee('Return charges');

    Livewire::test(ViewInspection::class, ['record' => $inspection->id])
        ->assertActionHidden('addCharges')
        ->assertActionVisible('download')
        ->callAction('download')->assertFileDownloaded();

    Livewire::test(RunInspection::class, ['record' => $inspection->id])->assertRedirect("/admin/inspections/{$inspection->id}");
});

it('serves photos only through a signed link to staff', function () {
    $inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_845, 8);
    $photo = InspectionPhoto::where('inspection_id', $inspection->id)->firstOrFail();
    $url = app(InspectionPhotos::class)->url($photo);

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    $this->get(route('admin.inspection-photo', $photo->id))->assertForbidden();
    auth()->logout();
    $this->get($url)->assertForbidden();
});

it('hides inspections from staff without booking access', function () {
    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get('/admin/inspections')->assertForbidden();
});

it('does not start a pickup for a booking without a car', function () {
    $this->reservation->update(['vehicle_id' => null]);

    Livewire::test(RunInspection::class, ['record' => $this->todo->id])
        ->assertNotified('Assign a car to this booking first.')
        ->assertRedirect('/admin/inspections');
    expect(Inspection::find($this->todo->id)->status)->toBe(InspectionStatus::ToDo);
});

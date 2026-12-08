<?php

use App\Enums\InspectionType;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;

/*
 * Viewing photos and PDFs on the booking hub must not use up the staff member's upload allowance:
 * Laravel's plain throttle:N,1 keeps one counter per user across every route, so the hub's
 * thumbnails made the next inspection photo fail with "The shot failed to upload".
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->travelTo($this->reservation->pickup_at->copy()->subHour());
    $this->inspection = runInspection($this->reservation, InspectionType::Pickup, $this->clerk, 27_200, 8);
    $this->actingAs($this->clerk);
});

it('still takes an inspection photo after staff viewed many photos and PDFs', function () {
    $photo = $this->inspection->photos()->firstOrFail();
    for ($i = 0; $i < 70; $i++) {
        $this->get(URL::temporarySignedRoute('admin.inspection-photo', now()->addMinutes(5), ['photo' => $photo->id]))->assertOk();
    }

    $upload = (new GenerateSignedUploadUrl)->forLocal();
    $this->post($upload, ['files' => [UploadedFile::fake()->image('front.jpg')]])->assertOk();
});

it('still limits each kind of file on its own', function () {
    $photo = $this->inspection->photos()->firstOrFail();
    $url = URL::temporarySignedRoute('admin.inspection-photo', now()->addMinutes(5), ['photo' => $photo->id]);
    for ($i = 0; $i < 240; $i++) {
        $this->get($url);
    }
    $this->get($url)->assertStatus(429);
});

<?php

use App\Enums\InspectionType;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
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
    Cache::store('limiter')->flush(); // counters from an earlier run
});

it('still takes an inspection photo after staff viewed many photos and PDFs', function () {
    $photo = $this->inspection->photos()->firstOrFail();
    for ($i = 0; $i < 70; $i++) {
        $this->get(URL::temporarySignedRoute('admin.inspection-photo', now()->addMinutes(5), ['photo' => $photo->id]))->assertOk();
    }

    $upload = (new GenerateSignedUploadUrl)->forLocal();
    $this->post($upload, ['files' => [UploadedFile::fake()->image('front.jpg')]])->assertOk();
});

it('lets staff page through bookings with photos quickly, but still limits photos', function () {
    // The hub, inspection pages and vehicle page show up to 16 thumbnails each; 30 pages a minute is 480.
    $photo = $this->inspection->photos()->firstOrFail();
    $url = URL::temporarySignedRoute('admin.inspection-photo', now()->addMinutes(5), ['photo' => $photo->id]);
    $limited = 0;
    for ($i = 0; $i < 601; $i++) {
        $status = $this->get($url)->getStatusCode();
        if ($status === 429) {
            $limited = $i;
            break;
        }
    }
    expect($limited)->toBe(600);
});

it('keeps rate-limit counters out of the database, where parallel thumbnail loads deadlock', function () {
    // A page loads up to 16 photos at once; with the database cache each one does "insert ignore into cache"
    // on the same row and MySQL deadlocks some of them (500s). Counters live in their own file store.
    // Outside tests the default is the file store; tests use in-memory counters (phpunit.xml) so they never
    // share counters with a running server.
    expect(file_get_contents(config_path('cache.php')))->toContain("'limiter' => env('CACHE_LIMITER_STORE', 'limiter')")
        ->and(config('cache.limiter'))->toBe('array')
        ->and(config('cache.stores.limiter.driver'))->toBe('file')
        ->and(config('cache.stores.limiter.path'))->toStartWith(storage_path('framework'));
});

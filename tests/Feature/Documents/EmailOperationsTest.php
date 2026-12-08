<?php

use App\Enums\StaffRole;
use App\Filament\Pages\Settings\BusinessDetails;
use App\Mail\PayLink;
use App\Mail\PickupReminder;
use App\Mail\TestEmail;
use App\Models\EmailLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia O.']);
    $this->reservation = paidWithSavedCard(confirmedBooking(siteFleet()));
    $this->reservation->update(['confirmed_at' => now()->subDays(3)]);
});

it('logs each email sent against its booking, without the message body', function () {
    config(['mail.default' => 'array']);
    Mail::to('jordan@example.com')->send(new PayLink($this->reservation->id));
    Mail::to('jordan@example.com')->send(new PickupReminder($this->reservation->id));

    $logs = EmailLog::orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('reservation_id')->unique()->all())->toBe([$this->reservation->id])
        ->and($logs[1]->mailable)->toBe('PickupReminder')
        ->and($logs[1]->subject)->toStartWith('See you Friday: pickup at 10:00 AM')
        ->and($logs[1]->status)->toBe('sent')
        ->and(array_keys($logs[1]->getAttributes()))->not->toContain('body');

    $this->actingAs($this->owner)->get('/admin/reservations/'.$this->reservation->id)->assertOk()
        ->assertSee(['Emails', 'Sent', 'Documents'])->assertSee('See you Friday: pickup at 10:00 AM');
});

it('sends the pickup reminder once, the day before, as set in settings', function () {
    Mail::fake();
    $this->travelTo(now()->setDate(2027, 6, 10)->setTime(11, 0));

    $this->artisan('reminders:pickup')->assertSuccessful();
    $this->artisan('reminders:pickup')->assertSuccessful();

    Mail::assertQueued(PickupReminder::class, 1);
    expect($this->reservation->refresh()->reminder_sent_at)->not->toBeNull()
        ->and((new PickupReminder($this->reservation->id))->render())->toContain('See you tomorrow, Jordan!')->toContain('Bring to pickup');
});

it('waits until the pickup is within the reminder time', function () {
    Mail::fake();
    setPolicy(['system.pickup_reminder_hours' => 12]);
    $this->travelTo(now()->setDate(2027, 6, 10)->setTime(9, 0));

    $this->artisan('reminders:pickup');

    Mail::assertNothingQueued();
});

it('sends a test email from Settings › Business details', function () {
    Mail::fake();
    $this->actingAs($this->owner);

    Livewire::test(BusinessDetails::class)
        ->assertSee(['Emails', 'Send the pickup reminder email this long before pickup', 'Send a test email'])
        ->callAction('testEmail', ['to' => 'owner@example.com'])
        ->assertNotified('Test email sent to owner@example.com');

    Mail::assertSent(TestEmail::class, fn ($m) => $m->hasTo('owner@example.com'));
});

it('uses the light logo on the dark email header, so it can be seen', function () {
    $html = (new PickupReminder($this->reservation->id))->render();
    $header = str($html)->after('background:#0b1f3f')->before('</td>')->toString();

    expect($header)->toContain('images/site/logo-email-light.png')
        ->and(public_path('images/site/logo-email-light.png'))->toBeFile();
});

it('lets a long link in the closing line wrap, so the email never scrolls sideways', function () {
    $html = (new PickupReminder($this->reservation->id))->render();
    $layout = file_get_contents(resource_path('views/mail/customer.blade.php'));

    expect($layout)->toMatch('/@if \(\$m\[\'closing\'\]\)<p style="[^"]*overflow-wrap:anywhere;word-break:break-word;/')
        ->and($html)->toContain('Bring to pickup');
});

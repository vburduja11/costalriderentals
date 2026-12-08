<?php

use App\Enums\StaffRole;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Filament\Resources\Staff\StaffResource;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
});

it('is for the owner only', function () {
    $this->actingAs($this->owner)->get(StaffResource::getUrl())->assertOk();
    $this->actingAs($this->manager)->get(StaffResource::getUrl())->assertForbidden();
});

it('invites a new staff member with a role and a set-your-password email', function () {
    Notification::fake();
    $this->actingAs($this->owner);

    Livewire::test(CreateStaff::class)
        ->fillForm(['name' => 'Jamie Cole', 'email' => 'jamie@example.com', 'role' => 'counter_staff'])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'jamie@example.com')->firstOrFail();
    expect($user->hasRole('counter_staff'))->toBeTrue();
    Notification::assertSentTo($user, StaffInvitation::class);
});

it('deactivates and reactivates staff, never deletes them', function () {
    $this->actingAs($this->owner);
    $staff = User::factory()->withRole(StaffRole::CounterStaff)->create();

    Livewire::test(ListStaff::class)
        ->assertActionDoesNotExist(TestAction::make('delete')->table($staff))
        ->callAction(TestAction::make('deactivate')->table($staff));
    expect($staff->fresh()->is_active)->toBeFalse();

    Livewire::test(ListStaff::class)->callAction(TestAction::make('reactivate')->table($staff));
    expect($staff->fresh()->is_active)->toBeTrue();
});

it('stops the owner deactivating their own account', function () {
    $this->actingAs($this->owner);

    Livewire::test(ListStaff::class)->assertActionHidden(TestAction::make('deactivate')->table($this->owner));
});

it('resets a staff member\'s multi-factor', function () {
    $this->actingAs($this->owner);
    $staff = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();

    Livewire::test(ListStaff::class)->callAction(TestAction::make('resetMfa')->table($staff));

    expect($staff->fresh()->getAppAuthenticationSecret())->toBeNull();
});

it('puts a working set-your-password link in the invite', function () {
    $staff = User::factory()->withRole(StaffRole::CounterStaff)->create(['name' => 'Jamie Cole']);

    $mail = (new StaffInvitation('Sarah Owner'))->toMail($staff);

    expect($mail->actionUrl)->toContain('/admin/password-reset/reset')
        ->and($mail->introLines[0])->toContain('Sarah Owner added you')
        ->and(Password::broker()->tokenExists($staff, (string) str($mail->actionUrl)->after('token=')->before('&')))->toBeTrue();
});

<?php

use App\Enums\StaffRole;
use App\Models\StripeEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    StripeEvent::create(['stripe_event_id' => 'evt_inbox_1', 'type' => 'payment_intent.succeeded', 'payload' => ['data' => ['object' => ['id' => 'pi_inbox']]],
        'received_at' => now(), 'attempts' => 2, 'last_error' => 'Stripe timed out']);
});

it('shows the webhook inbox to managers', function () {
    $manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();

    $this->actingAs($manager)->get('/admin/settings/stripe-events')
        ->assertOk()->assertSee('payment_intent.succeeded')->assertSee('pi_inbox')->assertSee('Stripe timed out');
});

it('keeps counter staff out of the webhook inbox', function () {
    $staff = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();

    $this->actingAs($staff)->get('/admin/settings/stripe-events')->assertForbidden();
});

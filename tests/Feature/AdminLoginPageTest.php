<?php

it('shows the Filament admin login page', function () {
    $this->get('/admin/login')->assertOk()->assertSee('Sign in');
});

it('sends guests from the admin to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

<?php

use App\Livewire\Site\ContactForm;
use App\Mail\ContactMessage;
use App\Models\BusinessHour;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->fleet = siteFleet();
});

it('links every main nav item to its own page', function () {
    $this->get('/')->assertOk()
        ->assertSee('href="'.route('about').'"', false)
        ->assertSee('href="'.route('faq').'"', false)
        ->assertSee('href="'.route('contact').'"', false)
        ->assertDontSee('href="#about"', false)
        ->assertDontSee('#contact"', false);
});

it('shows the about page with its own content and the fleet', function () {
    $this->get('/about')->assertOk()
        ->assertSee('Your Local Rental Team on the Emerald Coast')
        ->assertSee('How We Rent')
        ->assertSee('Toyota Sienna')
        ->assertSee('aria-current="page"', false);
});

it('shows every FAQ topic, with answers from Business rules', function () {
    setPolicy(['drivers.min_age' => 23]);

    $this->get('/faq')->assertOk()
        ->assertSee('Booking & payment')
        ->assertSee('Drivers & requirements')
        ->assertSee('Pickup & return')
        ->assertSee('23')
        ->assertSee('"@type":"FAQPage"', false);
});

it('keeps a short FAQ on the homepage that links to the full page', function () {
    $this->get('/')->assertOk()->assertSee('See all questions')->assertDontSee('Which payment methods do you accept?');
});

it('shows the opening hours from settings on the contact page', function () {
    BusinessHour::create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '18:00', 'is_closed' => false]);
    BusinessHour::create(['weekday' => 0, 'is_closed' => true]);

    $this->get('/contact')->assertOk()
        ->assertSee('8:00 AM – 6:00 PM')
        ->assertSee('Closed')
        ->assertSee('To be confirmed');
});

it('emails a contact message to the team, with replies going to the customer', function () {
    Mail::fake();
    config(['site.contact_email' => 'team@example.com']);

    Livewire::test(ContactForm::class)
        ->set('name', 'Jordan Rivera')->set('email', 'jordan@example.com')
        ->set('topic', 'existing')->set('reservation', 'CR-10001')
        ->set('message', 'Can I change my pickup time to 9 AM?')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('sent', true)
        ->assertSet('message', '');

    Mail::assertQueued(ContactMessage::class, function (ContactMessage $m) {
        return $m->hasTo('team@example.com') && $m->hasReplyTo('jordan@example.com')
            && $m->reservation === 'CR-10001' && $m->topic === 'An existing booking';
    });
});

it('checks the contact form and ignores bots', function () {
    Mail::fake();

    Livewire::test(ContactForm::class)->call('send')->assertHasErrors(['name', 'email', 'message']);

    Livewire::test(ContactForm::class)
        ->set('name', 'Bot')->set('email', 'bot@example.com')->set('message', 'Buy cheap things now!')
        ->set('website', 'http://spam.example')
        ->call('send')->assertSet('sent', true);

    Mail::assertNothingQueued();
});

it('lists the new pages in the sitemap', function () {
    $this->get('/sitemap.xml')->assertOk()->assertSee(route('about'))->assertSee(route('faq'))->assertSee(route('contact'));
});

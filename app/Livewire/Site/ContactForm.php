<?php

namespace App\Livewire\Site;

use App\Mail\ContactMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Validate;
use Livewire\Component;

/** Contact page form. The message is emailed to the team; nothing is stored. */
class ContactForm extends Component
{
    public const TOPICS = [
        'booking' => 'A new booking',
        'existing' => 'An existing booking',
        'vehicles' => 'Vehicles and availability',
        'other' => 'Something else',
    ];

    #[Validate('required|string|max:100')]
    public string $name = '';

    #[Validate('required|email:rfc|max:150')]
    public string $email = '';

    #[Validate('nullable|string|max:30')]
    public string $phone = '';

    #[Validate('required|in:booking,existing,vehicles,other')]
    public string $topic = 'booking';

    #[Validate('nullable|string|max:20')]
    public string $reservation = '';

    #[Validate('required|string|min:10|max:2000')]
    public string $message = '';

    /** Honeypot: people never see or fill this field. */
    public string $website = '';

    public bool $sent = false;

    public function send(): void
    {
        $this->validate();

        if ($this->website !== '') {
            $this->sent = true; // Quietly drop bots.

            return;
        }

        $key = 'contact-form:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('message', 'Too many messages. Please call or text us instead.');

            return;
        }
        RateLimiter::hit($key, 600);

        Mail::to(config('site.contact_email'))->queue(new ContactMessage(
            name: trim($this->name),
            email: trim($this->email),
            phone: trim($this->phone) ?: null,
            topic: self::TOPICS[$this->topic],
            reservation: trim($this->reservation) ?: null,
            body: trim($this->message),
        ));

        $this->reset(['name', 'email', 'phone', 'reservation', 'message']);
        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.site.contact-form', ['topics' => self::TOPICS]);
    }
}

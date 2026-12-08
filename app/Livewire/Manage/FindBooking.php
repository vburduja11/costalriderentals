<?php

namespace App\Livewire\Manage;

use App\Domain\Manage\BookingAccess;
use App\Models\Reservation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/** Figma MB-01 "Find my booking": number + email or mobile → 6-digit code by email. */
class FindBooking extends Component
{
    public string $number = '';

    public string $contact = '';

    public string $code = '';

    public ?string $sentTo = null;

    public int $wait = 0;

    /** Locked once the code is sent, so the code is checked against that booking only. */
    public ?string $bookingId = null;

    public function sendCode(BookingAccess $access): void
    {
        $this->validate(['number' => ['required', 'string', 'max:20'], 'contact' => ['required', 'string', 'max:160']],
            ['number.required' => 'Enter your reservation number.', 'contact.required' => 'Enter the email or mobile on the booking.']);
        if (! $this->throttle('manage-find')) {
            return;
        }
        $reservation = $access->find($this->number, $this->contact);
        if ($reservation?->customer === null) {
            $this->addError('number', 'We couldn’t find that booking. Check the number in your confirmation email.');

            return;
        }
        $customer = $reservation->customer;
        $access->sendCode($reservation, request()->ip());
        $this->bookingId = $reservation->public_id;
        $this->sentTo = BookingAccess::maskEmail($customer->email);
        $this->wait = $access->waitSeconds($reservation);
        $this->code = '';
        $this->resetErrorBag();
    }

    public function resend(BookingAccess $access): void
    {
        $reservation = $this->reservation();
        if ($reservation !== null && $this->throttle('manage-find')) {
            $access->sendCode($reservation, request()->ip());
            $this->wait = $access->waitSeconds($reservation);
        }
    }

    public function verify(BookingAccess $access): mixed
    {
        $reservation = $this->reservation();
        if ($reservation === null) {
            return null;
        }
        if (! $this->throttle('manage-code', 10) || ! $access->verify($reservation, $this->code)) {
            $this->addError('code', 'That code is not right or has expired. Check the latest email or send a new code.');
            $this->code = '';

            return null;
        }

        return $this->redirectRoute('manage.show', ['reservation' => $reservation->public_id]);
    }

    public function startOver(): void
    {
        $this->reset(['code', 'sentTo', 'bookingId', 'wait']);
    }

    private function reservation(): ?Reservation
    {
        return $this->bookingId ? Reservation::where('public_id', $this->bookingId)->first() : null;
    }

    private function throttle(string $name, int $perMinute = 5): bool
    {
        $key = $name.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            $this->addError($name === 'manage-code' ? 'code' : 'number', 'Too many tries. Wait a minute and try again.');

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    public function render(): View
    {
        return view('livewire.manage.find-booking')
            ->layout('components.site.layout', ['title' => 'Manage my booking', 'noindex' => true]);
    }
}

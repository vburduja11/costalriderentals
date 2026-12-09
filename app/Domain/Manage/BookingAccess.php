<?php

namespace App\Domain\Manage;

use App\Mail\ManageBookingCode;
use App\Models\BookingAccessCode;
use App\Models\Reservation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Getting into Manage My Booking without an account (spec I5): booking number + the email or
 * phone on it → a 6-digit code by email (10 minutes, 5 tries) and a signed link (7 days).
 * Codes go by email only: text messages would need a paid SMS service.
 */
final class BookingAccess
{
    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const LINK_DAYS = 7;

    private const SESSION = 'manage.granted';

    public function find(string $number, string $contact): ?Reservation
    {
        $number = mb_strtoupper(trim($number));
        if (preg_match('/^\d+$/', $number)) {
            $number = 'CR-'.$number;
        }
        $reservation = Reservation::with('customer')->where('number', $number)->first();
        $customer = $reservation?->customer;
        if ($customer === null) {
            return null;
        }
        $contact = trim($contact);
        $digits = fn (?string $v) => substr((string) preg_replace('/\D/', '', (string) $v), -10);
        $matches = str_contains($contact, '@')
            ? mb_strtolower($contact) === mb_strtolower($customer->email)
            : strlen($digits($contact)) === 10 && $digits($contact) === $digits($customer->phone);

        return $matches ? $reservation : null;
    }

    /** Seconds until another code may be sent; 0 when it may. */
    public function waitSeconds(Reservation $reservation): int
    {
        // Only a code still waiting to be used holds back a new one: once it is used (say on another
        // device), the renter would otherwise be told "code sent" and get nothing for a minute.
        $last = BookingAccessCode::where('reservation_id', $reservation->id)->latest('id')->first();
        if ($last !== null && ($last->used_at !== null || $last->expires_at <= now())) {
            return 0;
        }

        return $last === null ? 0 : max(0, self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now()));
    }

    public function sendCode(Reservation $reservation, ?string $ip = null): void
    {
        if ($this->waitSeconds($reservation) > 0) {
            return;
        }
        BookingAccessCode::where('reservation_id', $reservation->id)->whereNull('used_at')->update(['expires_at' => now()]);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        BookingAccessCode::create([
            'reservation_id' => $reservation->id, 'code_hash' => $this->hash($reservation, $code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES), 'ip' => $ip,
        ]);
        Mail::to($reservation->customer?->email)->send(new ManageBookingCode($reservation->id, $code, $this->link($reservation)));
    }

    public function verify(Reservation $reservation, string $code): bool
    {
        $row = BookingAccessCode::where('reservation_id', $reservation->id)->whereNull('used_at')
            ->where('expires_at', '>', now())->latest('id')->first();
        if ($row === null || $row->attempts >= self::MAX_ATTEMPTS) {
            return false;
        }
        if (! hash_equals($row->code_hash, $this->hash($reservation, preg_replace('/\D/', '', $code) ?? ''))) {
            $row->increment('attempts');

            return false;
        }
        $row->update(['used_at' => now()]);
        $this->grant($reservation);

        return true;
    }

    public function link(Reservation $reservation, int $days = self::LINK_DAYS): string
    {
        return URL::temporarySignedRoute('manage.show', now()->addDays($days), ['reservation' => $reservation->public_id]);
    }

    /** Opens Manage My Booking on the counter iPad straight on the deposit card form (valid 1 hour). */
    public function depositCardLink(Reservation $reservation): string
    {
        return URL::temporarySignedRoute('manage.show', now()->addHour(), ['reservation' => $reservation->public_id, 'deposit' => 'card']);
    }

    /** This browser may open the booking for the next 2 hours. */
    public function grant(Reservation $reservation): void
    {
        $granted = (array) session(self::SESSION, []);
        $granted[$reservation->public_id] = now()->addHours(2)->getTimestamp();
        session([self::SESSION => $granted]);
        session()->regenerate();
    }

    public function isGranted(Reservation $reservation): bool
    {
        $until = ((array) session(self::SESSION, []))[$reservation->public_id] ?? 0;

        return is_int($until) && $until > now()->getTimestamp();
    }

    /** "j•••@example.com" */
    public static function maskEmail(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 1).'•••@'.$domain;
    }

    private function hash(Reservation $reservation, string $code): string
    {
        return hash_hmac('sha256', "{$reservation->id}|{$code}", (string) config('app.key'));
    }
}

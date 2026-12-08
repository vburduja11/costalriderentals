<?php

namespace App\Domain\Booking;

use RuntimeException;

/** The customer's hold ran out (or was booked or released) while they were checking out. */
final class HoldExpired extends RuntimeException
{
    public function __construct(string $message = 'Your hold has expired. Please choose your vehicle again.')
    {
        parent::__construct($message);
    }
}

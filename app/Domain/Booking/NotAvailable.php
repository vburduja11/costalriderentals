<?php

namespace App\Domain\Booking;

use RuntimeException;

/** The car or an extra was taken for those dates; the message is for customers. */
final class NotAvailable extends RuntimeException {}

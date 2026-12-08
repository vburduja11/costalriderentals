<?php

namespace App\Domain\Booking;

enum DeliveryFeeStatus: string
{
    case Priced = 'priced';
    case ToBeConfirmed = 'to_be_confirmed';
    case QuoteByPhone = 'quote_by_phone';
    case NotServed = 'not_served';
    case NeedsAddress = 'needs_address';
}

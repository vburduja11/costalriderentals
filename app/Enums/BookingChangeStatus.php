<?php

namespace App\Enums;

enum BookingChangeStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Applied = 'applied';
    case Declined = 'declined';
    case Abandoned = 'abandoned';
}

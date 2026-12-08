<?php

namespace App\Enums;

/** How much the customer pays when booking online (Policy 12, money.booking_payment_plans). */
enum PaymentPlan: string
{
    case Full = 'full';
    case Part = 'part';
}

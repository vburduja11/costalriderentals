<?php

namespace App\Enums;

/**
 * How much the customer pays when booking online. The owner decided (Dec 2026): full payment only,
 * so a booking is always paid in full when it is made. Kept as an enum for the stored column.
 */
enum PaymentPlan: string
{
    case Full = 'full';
}

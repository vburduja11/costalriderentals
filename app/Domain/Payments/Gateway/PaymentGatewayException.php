<?php

namespace App\Domain\Payments\Gateway;

use RuntimeException;

/** Stripe refused or could not be reached. The message is safe to log, never to show as-is. */
class PaymentGatewayException extends RuntimeException {}

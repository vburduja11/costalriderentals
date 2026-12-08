<?php

namespace App\Enums;

enum SignatureRole: string
{
    case Renter = 'renter';
    case AdditionalDriver = 'additional_driver';
    case Staff = 'staff';
}

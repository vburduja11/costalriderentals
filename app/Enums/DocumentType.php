<?php

namespace App\Enums;

/** Every generated PDF (spec I3 documents.type). */
enum DocumentType: string
{
    case Agreement = 'agreement';
    case InspectionPickup = 'inspection_pickup';
    case InspectionReturn = 'inspection_return';
    case Confirmation = 'confirmation';
    case Invoice = 'invoice';
    case Receipt = 'receipt';
    case DepositHoldReceipt = 'deposit_hold_receipt';
    case AdditionalChargesInvoice = 'additional_charges_invoice';
    case DepositRelease = 'deposit_release';
    case RefundReceipt = 'refund_receipt';

    public function label(): string
    {
        return match ($this) {
            self::Agreement => 'Rental agreement',
            self::InspectionPickup => 'Pickup inspection report',
            self::InspectionReturn => 'Return inspection report',
            self::Confirmation => 'Reservation confirmation',
            self::Invoice => 'Invoice',
            self::Receipt => 'Payment receipt',
            self::DepositHoldReceipt => 'Deposit hold receipt',
            self::AdditionalChargesInvoice => 'Additional charges invoice',
            self::DepositRelease => 'Deposit release notice',
            self::RefundReceipt => 'Refund receipt',
        };
    }
}

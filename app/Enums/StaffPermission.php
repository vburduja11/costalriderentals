<?php

namespace App\Enums;

/**
 * Staff abilities, from the role matrix in spec page I4.
 */
enum StaffPermission: string
{
    case ManageBookings = 'manage bookings';
    case ApproveDrivers = 'approve drivers';
    case TakePayments = 'take payments';
    case ManageDepositsAndRefunds = 'manage deposits and refunds';
    case ViewFleet = 'view fleet';
    case ManageFleet = 'manage fleet';
    case ViewReports = 'view reports';
    case EditBusinessRules = 'edit business rules';
    case ApproveBusinessRules = 'approve business rules';
    case VoidAgreements = 'void agreements';
    case ManageStaff = 'manage staff';
    case ViewActivityLog = 'view activity log';

    /**
     * Roles that get this permission by default.
     *
     * Counter staff + deposits/refunds is "Needs client approval" in the spec,
     * so it is off until the owner decides (phase 1 makes it a setting).
     *
     * @return list<StaffRole>
     */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::ManageBookings,
            self::ApproveDrivers,
            self::TakePayments,
            self::ViewFleet => [StaffRole::Owner, StaffRole::Manager, StaffRole::CounterStaff],

            self::ManageDepositsAndRefunds,
            self::ManageFleet,
            self::ViewReports,
            self::EditBusinessRules,
            self::VoidAgreements => [StaffRole::Owner, StaffRole::Manager],

            self::ApproveBusinessRules,
            self::ManageStaff,
            self::ViewActivityLog => [StaffRole::Owner],
        };
    }
}

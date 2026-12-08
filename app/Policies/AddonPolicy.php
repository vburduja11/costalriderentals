<?php

namespace App\Policies;

use App\Enums\StaffPermission;
use App\Models\Addon;
use App\Models\User;

/** Spec I4: fleet, extras and zones — Owner and Manager edit, counter staff view only. */
class AddonPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(StaffPermission::ViewFleet->value);
    }

    public function view(User $user, Addon $record): bool
    {
        return $user->can(StaffPermission::ViewFleet->value);
    }

    public function create(User $user): bool
    {
        return $user->can(StaffPermission::ManageFleet->value);
    }

    public function update(User $user, Addon $record): bool
    {
        return $user->can(StaffPermission::ManageFleet->value);
    }

    /** Records are retired or switched off, never deleted: bookings point at them. */
    public function delete(User $user, Addon $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

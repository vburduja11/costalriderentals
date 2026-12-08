<?php

namespace App\Domain\Drivers\Actions;

use App\Enums\DriverApprovalStatus;
use App\Enums\StaffPermission;
use App\Mail\DriverReviewed;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/** A staff decision on a driver (Policy 5: checked by hand). Every decision is saved with who and when, and the renter is emailed. */
final class ReviewDriver
{
    /** @param array<string, bool> $checklist */
    public function approve(Driver $driver, User $staff, array $checklist): Driver
    {
        $missing = array_diff(array_keys(Driver::CHECKS), array_keys(array_filter($checklist)));
        if ($missing !== []) {
            throw new InvalidArgumentException('Tick every check before approving: '.implode(', ', array_map(fn ($k) => Driver::CHECKS[$k], $missing)).'.');
        }

        return $this->decide($driver, $staff, DriverApprovalStatus::Approved, null, $checklist);
    }

    public function askForNewPhoto(Driver $driver, User $staff, string $reason): Driver
    {
        return $this->decide($driver, $staff, DriverApprovalStatus::NeedsNewPhoto, $this->reason($reason));
    }

    public function reject(Driver $driver, User $staff, string $reason): Driver
    {
        return $this->decide($driver, $staff, DriverApprovalStatus::Rejected, $this->reason($reason));
    }

    /** @param array<string, bool>|null $checklist */
    private function decide(Driver $driver, User $staff, DriverApprovalStatus $status, ?string $reason, ?array $checklist = null): Driver
    {
        if (! $staff->can(StaffPermission::ApproveDrivers->value)) {
            throw new AuthorizationException('You can’t approve drivers.');
        }

        DB::transaction(function () use ($driver, $staff, $status, $reason, $checklist) {
            $driver->update([
                'approval_status' => $status,
                'checklist' => $checklist ?? $driver->checklist,
                'rejection_reason' => $reason,
                'reviewed_by' => $staff->id,
                'reviewed_at' => now(),
            ]);
        });

        $reservation = $driver->reservations()->with('customer')->latest('pickup_at')->first();
        $to = array_values(array_unique(array_filter([$reservation?->customer?->email, $driver->email])));
        if ($to !== []) {
            Mail::to($to)->queue(new DriverReviewed($driver->id, $reservation?->id));
        }

        return $driver->refresh();
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidArgumentException('Tell the customer what to fix, in a sentence.');
        }

        return mb_substr($reason, 0, 500);
    }
}

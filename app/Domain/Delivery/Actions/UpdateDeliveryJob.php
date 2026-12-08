<?php

namespace App\Domain\Delivery\Actions;

use App\Enums\DeliveryJobStatus;
use App\Enums\StaffPermission;
use App\Models\DeliveryJob;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Staff assign who drives a delivery or collection, and mark it done. */
final class UpdateDeliveryJob
{
    public function assign(DeliveryJob $job, ?User $driver, User $staff, ?string $notes = null): DeliveryJob
    {
        $this->authorize($staff);
        if ($job->status !== DeliveryJobStatus::ToDo) {
            throw ValidationException::withMessages(['job' => 'This job is already '.mb_strtolower($job->status->label()).'.']);
        }
        if ($driver !== null && ! $driver->is_active) {
            throw ValidationException::withMessages(['job' => "{$driver->name} is not an active staff member."]);
        }
        $job->update(['assigned_to' => $driver?->id, 'notes' => $notes ?? $job->notes]);

        return $job;
    }

    public function complete(DeliveryJob $job, User $staff): DeliveryJob
    {
        $this->authorize($staff);
        if ($job->status !== DeliveryJobStatus::ToDo) {
            throw ValidationException::withMessages(['job' => 'This job is already '.mb_strtolower($job->status->label()).'.']);
        }
        $job->update(['status' => DeliveryJobStatus::Done, 'completed_at' => now(), 'completed_by' => $staff->id]);

        return $job;
    }

    private function authorize(User $staff): void
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not change delivery jobs.');
        }
    }
}

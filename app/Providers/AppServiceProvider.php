<?php

namespace App\Providers;

use App\Domain\Settings\Policy;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Policy::class);
    }

    public function boot(): void
    {
        // Role matrix (spec I4): counter staff may handle deposits and refunds
        // only once the owner has approved the setting that allows it.
        Gate::after(function (User $user, string $ability, ?bool $result) {
            if ($result !== null || $ability !== StaffPermission::ManageDepositsAndRefunds->value) {
                return $result;
            }

            return $user->is_active
                && $user->hasRole(StaffRole::CounterStaff->value)
                && app(Policy::class)->approvedValue('system.counter_staff_can_refund') === true;
        });
    }
}

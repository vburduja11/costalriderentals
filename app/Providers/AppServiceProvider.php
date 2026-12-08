<?php

namespace App\Providers;

use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\StripePaymentGateway;
use App\Domain\Settings\Actions\ReopenManagedSetting;
use App\Domain\Settings\Policy;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Listeners\LogEmails;
use App\Models\Addon;
use App\Models\BusinessHour;
use App\Models\DeliveryZone;
use App\Models\DeliveryZoneZip;
use App\Models\Fee;
use App\Models\Location;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\VehicleClass;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Policy::class);

        $this->app->singleton(PaymentGateway::class, function () {
            $secret = config('services.stripe.secret');
            // Test keys only until the launch phase switches this on deliberately.
            if (is_string($secret) && str_starts_with($secret, 'sk_live_') && ! config('services.stripe.allow_live')) {
                throw new \LogicException('Live Stripe keys are not allowed yet. Use test keys (sk_test_…).');
            }

            return new StripePaymentGateway(
                is_string($secret) ? $secret : null,
                is_string($key = config('services.stripe.key')) ? $key : null,
                (string) config('services.stripe.api_version'),
            );
        });
    }

    public function boot(): void
    {
        // Each kind of staff file gets its own allowance. Plain throttle:N,1 keeps one counter per user
        // across every route, so viewing hub thumbnails and PDFs used up the inspection photo uploads.
        foreach (['license-images' => 60, 'documents' => 60, 'inspection-photos' => 240, 'uploads' => 60] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)->by($name.'|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        }
        config(['livewire.temporary_file_upload.middleware' => 'throttle:uploads']);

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

        $this->reopenApprovalsWhenManagedValuesChange();

        Event::listen(MessageSent::class, [LogEmails::class, 'sent']);
        Event::listen(JobFailed::class, [LogEmails::class, 'failed']);
    }

    /**
     * An approved deposit, price, fee or opening hour that changes goes back to the
     * owner. Only the columns that make up the approved value count.
     */
    private function reopenApprovalsWhenManagedValuesChange(): void
    {
        $watch = [
            VehicleClass::class => ['money.deposit_amounts', ['deposit_cents', 'is_active']],
            Addon::class => ['booking.addon_prices', ['price_cents', 'pricing_model', 'max_charge_cents', 'is_active']],
            Location::class => ['booking.delivery_zones', ['fee_type', 'delivery_fee_cents', 'collection_fee_cents', 'is_active']],
            DeliveryZone::class => ['booking.delivery_zones', ['min_miles', 'max_miles', 'delivery_fee_cents', 'collection_fee_cents', 'after_hours_fee_cents', 'quote_only', 'is_active']],
            DeliveryZoneZip::class => ['booking.delivery_zones', ['zip']],
            BusinessHour::class => ['trip.pickup_return_hours', ['opens_at', 'closes_at', 'is_closed']],
            TaxRate::class => ['money.taxes_and_fees', ['name', 'rate_bps', 'applies_to', 'is_active']],
            Fee::class => ['money.taxes_and_fees', ['label', 'amount_cents', 'per', 'taxable', 'is_active']],
        ];

        foreach ($watch as $model => [$key, $columns]) {
            $reopen = fn () => app(ReopenManagedSetting::class)->run($key);

            $model::created($reopen);
            $model::updated(function (Model $record) use ($columns, $reopen) {
                if ($record->wasChanged($columns)) {
                    $reopen();
                }
            });
            $model::deleted($reopen);
        }
    }
}

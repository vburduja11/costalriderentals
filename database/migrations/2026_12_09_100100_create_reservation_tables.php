<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reservations, their extras and checkout holds (spec I2). Lines, drivers,
 * extensions and delivery jobs arrive with the phases that write them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->ulid('public_id')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending_payment');
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->dateTime('checked_out_at')->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->foreignId('pickup_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('return_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->json('pickup_address')->nullable();
            $table->json('return_address')->nullable();
            $table->foreignId('pickup_zone_id')->nullable()->constrained('delivery_zones')->restrictOnDelete();
            $table->foreignId('return_zone_id')->nullable()->constrained('delivery_zones')->restrictOnDelete();
            $table->unsignedSmallInteger('billable_days')->default(1);
            $table->unsignedBigInteger('daily_rate_cents')->default(0);
            foreach (['subtotal', 'addons', 'delivery_fee', 'collection_fee', 'fees', 'tax', 'discount', 'total', 'paid', 'refunded', 'balance', 'deposit'] as $money) {
                $table->bigInteger("{$money}_cents")->default(0);
            }
            $table->unsignedInteger('miles_allowed')->nullable();
            $table->json('policy_snapshot')->nullable();
            $table->string('source', 10)->default('web');
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vehicle_id', 'pickup_at', 'return_at']);
            $table->index(['vehicle_class_id', 'pickup_at', 'return_at']);
            $table->index(['status', 'pickup_at']);
            $table->index(['status', 'return_at']);
        });

        Schema::create('reservation_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('quantity');
            $table->string('pricing_model', 10)->nullable();
            $table->unsignedBigInteger('unit_price_cents')->nullable();
            $table->unsignedBigInteger('total_cents')->nullable();
            $table->timestamps();

            $table->unique(['reservation_id', 'addon_id']);
        });

        Schema::create('reservation_holds', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('vehicle_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->cascadeOnDelete();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->json('addons')->nullable();
            $table->dateTime('expires_at');
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->index(['vehicle_class_id', 'expires_at', 'pickup_at', 'return_at'], 'reservation_holds_live_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_holds');
        Schema::dropIfExists('reservation_addons');
        Schema::dropIfExists('reservations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments, reservation lines, the Stripe webhook inbox and number sequences (spec I2, I3).
 * Deposits and refunds arrive in phase 9.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30);
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedBigInteger('next_value');
            $table->timestamps();

            $table->unique(['key', 'year']);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('payment_plan', 10)->nullable()->after('deposit_cents');
            $table->dateTime('payment_expires_at')->nullable()->after('payment_plan');
            $table->dateTime('confirmed_at')->nullable()->after('payment_expires_at');
            $table->text('checkout_details')->nullable()->after('customer_notes'); // encrypted: renter and drivers as typed online
            $table->boolean('sms_opt_in')->default(false)->after('checkout_details');
            $table->index(['status', 'payment_expires_at']);
        });

        // The bill, line by line, frozen when the booking is made (spec I2).
        Schema::create('reservation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('description');
            $table->decimal('quantity', 8, 2)->default(1);
            $table->bigInteger('unit_cents')->nullable();
            $table->bigInteger('amount_cents');
            $table->boolean('taxable')->default(false);
            $table->foreignId('addon_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['reservation_id', 'kind']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('purpose', 30);
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('stripe_payment_method_id')->nullable();
            $table->string('stripe_charge_id')->nullable();
            $table->string('card_brand', 20)->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->unsignedTinyInteger('card_exp_month')->nullable();
            $table->unsignedSmallInteger('card_exp_year')->nullable();
            $table->string('card_funding', 10)->nullable();
            $table->bigInteger('amount_cents');
            $table->bigInteger('captured_cents')->default(0);
            $table->bigInteger('refunded_cents')->default(0);
            $table->string('capture_method', 10)->default('automatic');
            $table->string('status', 30)->default('requires_payment_method');
            $table->dateTime('capture_before')->nullable();
            $table->boolean('extended_authorization')->default(false);
            $table->string('failure_code')->nullable();
            $table->string('failure_message')->nullable();
            $table->string('receipt_number', 20)->nullable()->unique();
            $table->dateTime('paid_at')->nullable();
            $table->string('idempotency_key')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reservation_id', 'purpose']);
            $table->index(['status', 'capture_before']);
        });

        Schema::create('stripe_events', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_event_id')->unique();
            $table->string('type', 80);
            $table->string('api_version', 40)->nullable();
            $table->boolean('livemode')->default(false);
            $table->json('payload');
            $table->dateTime('received_at');
            $table->dateTime('processed_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['processed_at', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('reservation_lines');
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['status', 'payment_expires_at']);
            $table->dropColumn(['payment_plan', 'payment_expires_at', 'confirmed_at', 'checkout_details', 'sms_opt_in']);
        });
        Schema::dropIfExists('number_sequences');
    }
};

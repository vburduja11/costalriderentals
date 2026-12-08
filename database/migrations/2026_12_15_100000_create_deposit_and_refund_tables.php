<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I3 "Payments, deposits and refunds": the life of each security deposit, and every refund. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete(); // the manual-capture PaymentIntent
            $table->bigInteger('amount_cents'); // Policy 8 snapshot
            $table->string('status', 20); // scheduled, held, renewing, captured, partially_captured, released, expired, failed
            $table->dateTime('place_at')->nullable(); // Policy 9
            $table->dateTime('held_at')->nullable();
            $table->dateTime('expires_at')->nullable(); // Stripe capture_before
            $table->bigInteger('captured_cents')->default(0);
            $table->bigInteger('released_cents')->default(0);
            $table->dateTime('settled_at')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('replaces_deposit_id')->nullable()->constrained('deposits')->nullOnDelete(); // Policy 10 renewals
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
            $table->index(['status', 'place_at']);
            $table->index('reservation_id');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->string('stripe_refund_id')->nullable()->unique();
            $table->bigInteger('amount_cents');
            $table->string('reason', 20); // cancellation, driver_rejected, overcharge, goodwill, other
            $table->string('note')->nullable();
            $table->string('status', 20)->default('pending'); // pending, succeeded, failed, canceled
            $table->string('failure_message')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->index('reservation_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('deposits');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I5 "Manage My Booking": one-time codes and customer changes waiting for payment. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash'); // never the code itself
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('used_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['reservation_id', 'expires_at']);
        });

        Schema::create('booking_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // dates, extend, extras, driver
            $table->json('payload');
            $table->bigInteger('old_total_cents');
            $table->bigInteger('new_total_cents');
            $table->bigInteger('difference_cents');
            $table->string('status', 20)->default('awaiting_payment'); // awaiting_payment, applied, declined, abandoned
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('applied_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['reservation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_changes');
        Schema::dropIfExists('booking_access_codes');
    }
};

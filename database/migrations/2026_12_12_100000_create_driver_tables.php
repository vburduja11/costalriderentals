<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I2 "Customers and drivers" + I8: drivers, encrypted license images and their view log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('email')->nullable();
            $table->text('date_of_birth');                     // encrypted
            $table->text('license_number')->nullable();         // encrypted
            $table->char('license_number_hash', 64)->nullable();
            $table->string('license_state', 80)->nullable();
            $table->string('license_country', 2)->default('US');
            $table->date('license_expires_on')->nullable();
            $table->string('approval_status', 20)->default('pending');
            $table->json('checklist')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('matched_at_pickup_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('matched_at_pickup_at')->nullable();
            $table->timestamps();

            $table->index('license_number_hash');
            $table->index(['approval_status', 'created_at']);
        });

        Schema::create('license_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->nullable()->constrained()->cascadeOnDelete();
            // Uploaded during checkout, before the driver record exists.
            $table->foreignId('reservation_hold_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slot', 20)->nullable();             // "renter" or an additional driver's key
            $table->string('side', 5);                          // front, back
            $table->string('disk', 20)->default('local');
            $table->string('path');                             // random name, encrypted contents
            $table->string('mime', 40);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->dateTime('uploaded_at');
            $table->dateTime('purge_after')->nullable();        // Policy 4
            $table->dateTime('purged_at')->nullable();
            $table->timestamps();

            $table->index(['purge_after', 'purged_at']);
            $table->index(['reservation_hold_id', 'slot', 'side']);
        });

        Schema::create('license_image_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_image_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('viewed_at');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();

            $table->index(['license_image_id', 'viewed_at']);
        });

        Schema::create('reservation_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->restrictOnDelete();
            $table->string('role', 12);                         // primary, additional
            $table->unsignedBigInteger('fee_cents')->default(0);
            $table->timestamps();

            $table->unique(['reservation_id', 'driver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_drivers');
        Schema::dropIfExists('license_image_views');
        Schema::dropIfExists('license_images');
        Schema::dropIfExists('drivers');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I2 "Places and delivery". Fees are cents and stay null until the owner sets them (Policy 26). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zip_codes', function (Blueprint $table) {
            $table->char('zip', 5)->primary();
            $table->string('city')->nullable();
            $table->string('county')->nullable();
            $table->char('state', 2)->default('FL');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('name');
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->char('state', 2)->default('FL');
            $table->char('zip', 5)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('fee_type');
            $table->unsignedBigInteger('delivery_fee_cents')->nullable();
            $table->unsignedBigInteger('collection_fee_cents')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('shown_online')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'shown_online', 'sort']);
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('areas')->nullable();
            $table->decimal('min_miles', 6, 2);
            $table->decimal('max_miles', 6, 2)->nullable();
            $table->unsignedBigInteger('delivery_fee_cents')->nullable();
            $table->unsignedBigInteger('collection_fee_cents')->nullable();
            $table->unsignedBigInteger('after_hours_fee_cents')->nullable();
            $table->boolean('quote_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'min_miles']);
        });

        Schema::create('delivery_zone_zips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_zone_id')->constrained()->cascadeOnDelete();
            $table->char('zip', 5)->unique();
            $table->timestamps();
        });

        Schema::create('business_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday')->unique();
            $table->string('opens_at', 5)->nullable();
            $table->string('closes_at', 5)->nullable();
            $table->boolean('is_closed')->default(false);
            $table->timestamps();
        });

        Schema::create('closures', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('reason');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closures');
        Schema::dropIfExists('business_hours');
        Schema::dropIfExists('delivery_zone_zips');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('zip_codes');
    }
};

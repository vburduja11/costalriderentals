<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I2 "Fleet". Money in cents. Deposit (Policy 8) and age override (Policy 1) stay null until decided. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('seats');
            $table->unsignedTinyInteger('bags')->default(0);
            $table->unsignedTinyInteger('doors')->default(4);
            $table->unsignedBigInteger('daily_rate_cents');
            $table->unsignedBigInteger('weekly_rate_cents')->nullable();
            $table->unsignedBigInteger('deposit_cents')->nullable();
            $table->unsignedTinyInteger('min_driver_age')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('shown_online')->default(true);
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_class_id')->constrained()->restrictOnDelete();
            $table->string('unit_number')->unique();
            $table->char('vin', 17)->unique();
            $table->string('plate');
            $table->char('plate_state', 2)->default('FL');
            $table->unsignedSmallInteger('year');
            $table->string('make');
            $table->string('model');
            $table->string('trim')->nullable();
            $table->string('color');
            $table->string('body_type')->nullable();
            $table->unsignedTinyInteger('seats');
            $table->unsignedInteger('max_payload_lbs')->nullable();
            $table->decimal('tank_gallons', 5, 1)->nullable();
            $table->string('fuel_type')->default('gasoline');
            $table->unsignedInteger('odometer')->default(0);
            $table->string('status')->default('available');
            $table->unsignedBigInteger('daily_rate_override_cents')->nullable();
            $table->date('acquired_on')->nullable();
            $table->unsignedBigInteger('acquisition_cost_cents')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vehicle_class_id', 'status']);
            $table->index('status');
        });

        Schema::create('vehicle_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('vehicle_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->unsignedBigInteger('amount_cents')->default(0);
            $table->date('incurred_on');
            $table->string('vendor')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'incurred_on']);
        });

        Schema::create('vehicle_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_blocks');
        Schema::dropIfExists('vehicle_costs');
        Schema::dropIfExists('vehicle_photos');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vehicle_classes');
    }
};

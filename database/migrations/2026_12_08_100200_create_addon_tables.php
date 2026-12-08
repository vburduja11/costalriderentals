<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I2 "Add-ons and their own inventory". Prices stay null until the owner confirms them (Policy 25). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('icon')->default('gift');
            $table->string('tone')->default('teal');
            $table->string('pricing_model')->nullable();
            $table->unsignedBigInteger('price_cents')->nullable();
            $table->unsignedBigInteger('max_charge_cents')->nullable();
            $table->unsignedTinyInteger('max_per_reservation')->default(1);
            $table->boolean('tracks_units')->default(true);
            $table->boolean('taxable')->default(true);
            $table->boolean('shown_online')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('addon_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('serial')->nullable();
            $table->string('status')->default('available');
            $table->date('expires_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['addon_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_units');
        Schema::dropIfExists('addons');
    }
};

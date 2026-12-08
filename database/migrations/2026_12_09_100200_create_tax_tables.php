<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Policy 13: sales taxes and fixed surcharges (spec I3). Starts empty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedInteger('rate_bps'); // basis points: 600 = 6%
            $table->json('applies_to')->nullable(); // line kinds; null = every taxable line
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('label', 80);
            $table->unsignedBigInteger('amount_cents');
            $table->string('per', 10); // day, trip
            $table->boolean('taxable')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fees');
        Schema::dropIfExists('tax_rates');
    }
};

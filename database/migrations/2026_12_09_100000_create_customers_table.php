<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The renter (spec I2). Drivers and license images arrive in phase 6. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('email')->unique();
            $table->string('phone', 30)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 40)->nullable();
            $table->string('zip', 12)->nullable();
            $table->string('country', 2)->default('US');
            $table->string('local_contact_name')->nullable();
            $table->string('local_contact_phone', 30)->nullable();
            $table->string('employer')->nullable();
            $table->string('employer_position')->nullable();
            $table->string('employer_address')->nullable();
            $table->string('employer_phone', 30)->nullable();
            $table->string('referred_by')->nullable();
            $table->string('insurance_company')->nullable();
            $table->string('insurance_agent')->nullable();
            $table->string('insurance_phone', 30)->nullable();
            $table->text('insurance_policy_number')->nullable(); // encrypted cast
            $table->string('stripe_customer_id')->nullable()->unique();
            $table->boolean('is_blocked')->default(false);
            $table->text('blocked_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['last_name', 'first_name']);
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};

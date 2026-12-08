<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec I3 "Inspections": pickup and return inspections on the iPad (paper page 3).
 * A "to do" row is made when a booking is paid (pickup) and when the car goes out (return),
 * so the Inspections list can show what is due today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->string('group'); // check (15 mechanical and safety) or condition (14 areas)
            $table->string('key')->unique();
            $table->string('label');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['group', 'sort']);
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // pickup, return
            $table->string('status')->default('to_do'); // to_do, in_progress, completed
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->unsignedInteger('odometer')->nullable();
            $table->string('odometer_photo_path')->nullable();
            $table->unsignedTinyInteger('fuel_eighths')->nullable();
            $table->boolean('all_good')->nullable();
            $table->boolean('no_new_damage')->nullable();
            $table->unsignedBigInteger('reconditioning_cents')->default(0);
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('charges_added_at')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['reservation_id', 'type']);
            $table->index(['vehicle_id', 'completed_at']);
            $table->index(['status', 'type']);
        });

        Schema::create('inspection_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_item_id')->constrained()->restrictOnDelete();
            $table->string('result'); // ok, issue, na (checks); good, fair, poor (conditions)
            $table->string('remarks')->nullable();
            $table->unsignedBigInteger('recondition_cents')->default(0);
            $table->timestamps();
            $table->unique(['inspection_id', 'inspection_item_id']);
        });

        Schema::create('inspection_damages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->string('view'); // left, right, front, rear, top
            $table->decimal('x_pct', 5, 2);
            $table->decimal('y_pct', 5, 2);
            $table->string('type'); // scratch, dent, chip, crack, stain, other
            $table->string('size')->nullable();
            $table->string('note')->nullable();
            $table->boolean('is_new')->default(false);
            $table->unsignedBigInteger('charge_cents')->nullable();
            $table->timestamps();
        });

        Schema::create('inspection_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_damage_id')->nullable()->constrained()->nullOnDelete();
            $table->string('angle'); // front, driver_side, back, passenger_side, dashboard, fuel_gauge, inside_front, inside_back, damage
            $table->string('disk')->default('local');
            $table->string('path');
            $table->string('compare_result')->nullable(); // return only: same, new_damage
            $table->timestamp('taken_at');
            $table->timestamps();
            $table->index(['inspection_id', 'angle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_photos');
        Schema::dropIfExists('inspection_damages');
        Schema::dropIfExists('inspection_results');
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('inspection_items');
    }
};

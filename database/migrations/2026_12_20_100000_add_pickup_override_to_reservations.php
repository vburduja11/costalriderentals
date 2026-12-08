<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner-only override to start a pickup with money still owed (who, when, how much, why). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('pickup_override_by')->nullable()->after('checked_out_at')->constrained('users')->nullOnDelete();
            $table->timestamp('pickup_override_at')->nullable()->after('pickup_override_by');
            $table->unsignedInteger('pickup_override_owed_cents')->nullable()->after('pickup_override_at');
            $table->string('pickup_override_reason', 500)->nullable()->after('pickup_override_owed_cents');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_override_by');
            $table->dropColumn(['pickup_override_at', 'pickup_override_owed_cents', 'pickup_override_reason']);
        });
    }
};

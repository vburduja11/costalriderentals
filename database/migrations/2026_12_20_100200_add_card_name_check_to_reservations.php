<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** More than one card on a booking: staff confirm every card is in the renter's or a listed driver's name. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('cards_confirmed_by')->nullable()->after('pickup_override_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('cards_confirmed_at')->nullable()->after('cards_confirmed_by');
            $table->unsignedTinyInteger('cards_confirmed_count')->nullable()->after('cards_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cards_confirmed_by');
            $table->dropColumn(['cards_confirmed_at', 'cards_confirmed_count']);
        });
    }
};

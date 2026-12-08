<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the payment saved its card to the renter's Stripe customer (setup_future_usage), so the
 * card can be used again for the deposit hold. A card from a payment that didn't save it is refused
 * by Stripe ("may not be used again").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('card_saved')->default(false)->after('is_deposit_card');
        });
        // Checkout and the deposit-card form have always saved the card; the Manage booking payment didn't.
        DB::table('payments')->where(fn ($q) => $q->where('purpose', 'booking')->orWhere('is_deposit_card', true))->update(['card_saved' => true]);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('card_saved');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_classes', function (Blueprint $table) {
            $table->string('transmission')->default('Automatic')->after('doors');
        });

        // Where the customer picked on step 1, and the driver details typed on step 3.
        // `details` is encrypted (names, birth dates, addresses, license numbers).
        Schema::table('reservation_holds', function (Blueprint $table) {
            $table->foreignId('pickup_location_id')->nullable()->after('return_at')->constrained('locations')->nullOnDelete();
            $table->foreignId('return_location_id')->nullable()->after('pickup_location_id')->constrained('locations')->nullOnDelete();
            $table->char('pickup_zip', 5)->nullable()->after('return_location_id');
            $table->char('return_zip', 5)->nullable()->after('pickup_zip');
            $table->string('pickup_address')->nullable()->after('return_zip');
            $table->string('return_address')->nullable()->after('pickup_address');
            $table->text('details')->nullable()->after('addons');
        });
    }

    public function down(): void
    {
        Schema::table('reservation_holds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_location_id');
            $table->dropConstrainedForeignId('return_location_id');
            $table->dropColumn(['pickup_zip', 'return_zip', 'pickup_address', 'return_address', 'details']);
        });
        Schema::table('vehicle_classes', function (Blueprint $table) {
            $table->dropColumn('transmission');
        });
    }
};

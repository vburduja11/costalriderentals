<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every PDF knows its booking, so the Documents page can filter and search by booking and customer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('reservation_id')->nullable()->after('documentable_id')->constrained()->nullOnDelete();
        });

        DB::table('documents')->where('documentable_type', 'App\\Models\\Reservation')->update(['reservation_id' => DB::raw('documentable_id')]);
        foreach (['payments' => 'App\\Models\\Payment', 'deposits' => 'App\\Models\\Deposit', 'refunds' => 'App\\Models\\Refund',
            'agreements' => 'App\\Models\\Agreement', 'inspections' => 'App\\Models\\Inspection'] as $table => $class) {
            DB::table('documents')->where('documentable_type', $class)->update([
                'reservation_id' => DB::raw("(select {$table}.reservation_id from {$table} where {$table}.id = documents.documentable_id)"),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reservation_id');
        });
    }
};

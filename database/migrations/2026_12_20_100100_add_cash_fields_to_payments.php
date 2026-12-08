<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cash at the counter: who received it, a note, and the owner's void (who, when, why). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 10)->default('card')->after('purpose');
            $table->foreignId('received_by')->nullable()->after('method')->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable()->after('received_by');
            $table->timestamp('voided_at')->nullable()->after('paid_at');
            $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable()->after('voided_by');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('received_by');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['method', 'note', 'voided_at', 'void_reason']);
        });
    }
};

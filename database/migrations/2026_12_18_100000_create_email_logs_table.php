<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec I7: each send and failure, shown on the reservation's Emails list. No message bodies are kept. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mailable', 80);
            $table->string('to', 191);
            $table->string('subject', 191);
            $table->string('status', 12);
            $table->string('error', 255)->nullable();
            $table->string('message_id', 191)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['reservation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agreements, initials, the signature audit and generated documents (spec I3).
 *
 * Signed rows never change: a correction is a new agreement version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_templates', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20)->unique();
            $table->string('title');
            // The 10 terms (number, title, summary, body, pending), the four acknowledgements,
            // the Florida insurance note, the law-enforcement notice and the e-sign consent.
            $table->json('body');
            $table->date('effective_from')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->morphs('documentable');
            $table->string('type', 40);
            $table->string('number', 30)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('disk', 20);
            $table->string('path');
            $table->char('sha256', 64);
            $table->unsignedInteger('size_bytes')->default(0);
            $table->dateTime('generated_at');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['documentable_type', 'documentable_id', 'type'], 'documents_owner_type_index');
        });

        Schema::create('agreements', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->string('number', 30)->unique();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('agreement_template_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('ready_to_sign');
            $table->json('data_snapshot')->nullable();
            $table->longText('terms_snapshot')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->string('sent_via', 10)->nullable(); // email
            $table->dateTime('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('opened_at')->nullable();
            $table->string('signed_channel', 20)->nullable(); // ipad_counter, online
            $table->dateTime('signed_at')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['reservation_id', 'version']);
            $table->index('status');
        });

        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->morphs('signable');
            $table->string('role', 20); // renter, additional_driver, staff
            $table->string('kind', 10); // full, initials
            $table->string('signer_name');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('image_path')->nullable(); // encrypted PNG on the private disk
            $table->string('channel', 20);
            $table->dateTime('signed_at');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('device_label', 100)->nullable();
            $table->char('document_hash', 64);
            $table->text('consent_text');
            $table->timestamps();
        });

        Schema::create('agreement_initials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained()->cascadeOnDelete();
            $table->string('term_key', 40); // term_1 … term_10, ack_*
            $table->foreignId('signature_id')->constrained()->restrictOnDelete();
            $table->dateTime('initialed_at');
            $table->timestamps();

            $table->unique(['agreement_id', 'term_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_initials');
        Schema::dropIfExists('signatures');
        Schema::dropIfExists('agreements');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('agreement_templates');
    }
};

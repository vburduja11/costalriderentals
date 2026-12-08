<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business details and the 27 business rules (spec I3 "settings").
 * Labels and types come from App\Domain\Settings\PolicyCatalog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 32)->index();
            $table->string('key', 120)->unique();
            $table->unsignedTinyInteger('policy_number')->nullable()->index();
            $table->string('label');
            $table->text('help')->nullable();
            $table->string('type', 32);
            $table->json('value')->nullable();
            $table->string('status', 32)->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};

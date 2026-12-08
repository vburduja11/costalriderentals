<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Staff are deactivated, never deleted, so history keeps their names.
            $table->boolean('is_active')->default(true)->after('password');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');

            // Multi-factor login (Filament). Secrets are encrypted by model casts.
            $table->text('app_authentication_secret')->nullable()->after('remember_token');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
            $table->boolean('has_email_authentication')->default(false)->after('app_authentication_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'is_active', 'deactivated_at', 'app_authentication_secret',
                'app_authentication_recovery_codes', 'has_email_authentication',
            ]);
        });
    }
};

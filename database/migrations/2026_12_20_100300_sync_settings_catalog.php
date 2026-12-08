<?php

use Database\Seeders\SettingsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds settings that were added to PolicyCatalog after install (e.g. rule 12 "Take cash at the
 * counter"), so saving that rule never fails. Stored values and approvals are never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new SettingsSeeder)->run();
    }

    public function down(): void {}
};

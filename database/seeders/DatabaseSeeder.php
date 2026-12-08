<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * No staff logins are seeded: create them with `php artisan staff:create`.
     * Sample data, when added, is fictional only.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class, ZipCodeSeeder::class]);
    }
}

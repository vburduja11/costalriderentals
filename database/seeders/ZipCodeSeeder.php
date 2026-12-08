<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/** Florida ZIP centres (US Census, public domain) for delivery distances. Safe to re-run. */
class ZipCodeSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('zips:import');
    }
}

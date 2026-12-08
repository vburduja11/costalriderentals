<?php

namespace App\Console\Commands;

use App\Models\ZipCode;
use Illuminate\Console\Command;

/**
 * Loads Florida ZIP centres. Reads either the US Census ZCTA gazetteer file
 * (tab separated: GEOID … INTPTLAT INTPTLONG) or our shipped CSV (zip,latitude,longitude).
 */
class ImportZipCodes extends Command
{
    protected $signature = 'zips:import {file? : Census gazetteer .txt or zip,latitude,longitude .csv}';

    protected $description = 'Load Florida ZIP code centres for delivery-zone distances';

    public function handle(): int
    {
        $file = $this->argument('file');
        $path = is_string($file) && $file !== '' ? $file : database_path('data/florida-zip-centres.csv');

        if (! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            return self::FAILURE;
        }

        $header = fgets($handle) ?: '';
        $delimiter = str_contains($header, "\t") ? "\t" : ',';
        $columns = array_map(fn (?string $c) => strtoupper(trim((string) $c)), str_getcsv(trim($header), $delimiter, '"', '\\'));
        $zipCol = array_search($columns[0] === 'ZIP' ? 'ZIP' : 'GEOID', $columns, true);
        $latCol = array_search($columns[0] === 'ZIP' ? 'LATITUDE' : 'INTPTLAT', $columns, true);
        $lonCol = array_search($columns[0] === 'ZIP' ? 'LONGITUDE' : 'INTPTLONG', $columns, true);

        if ($zipCol === false || $latCol === false || $lonCol === false) {
            $this->error('Unrecognised file: expected a Census gazetteer or zip,latitude,longitude CSV.');

            return self::FAILURE;
        }

        $rows = [];
        while (($line = fgets($handle)) !== false) {
            $cells = array_map(fn (?string $c) => trim((string) $c), str_getcsv(trim($line), $delimiter, '"', '\\'));
            $zip = str_pad($cells[$zipCol] ?? '', 5, '0', STR_PAD_LEFT);

            // Florida ZIPs are 32004–34997.
            if ($zip < '32004' || $zip > '34997') {
                continue;
            }

            $rows[] = ['zip' => $zip, 'state' => 'FL', 'latitude' => (float) $cells[$latCol], 'longitude' => (float) $cells[$lonCol], 'created_at' => now(), 'updated_at' => now()];
        }
        fclose($handle);

        foreach (array_chunk($rows, 500) as $chunk) {
            ZipCode::upsert($chunk, ['zip'], ['latitude', 'longitude', 'updated_at']);
        }

        $this->info(count($rows).' Florida ZIP codes loaded.');

        return self::SUCCESS;
    }
}

<?php

use App\Models\ZipCode;

it('imports Florida ZIP centres from the Census gazetteer file and skips other states', function () {
    $file = tempnam(sys_get_temp_dir(), 'zcta');
    file_put_contents($file, implode("\n", [
        "GEOID\tALAND\tAWATER\tALAND_SQMI\tAWATER_SQMI\tINTPTLAT\tINTPTLONG",
        "32548\t1\t1\t1\t1\t30.405800\t-86.618800",
        "10001\t1\t1\t1\t1\t40.750000\t-73.997000",
        "34997\t1\t1\t1\t1\t27.100000\t-80.200000",
    ]));

    $this->artisan('zips:import', ['file' => $file])->assertSuccessful();

    expect(ZipCode::pluck('zip')->all())->toBe(['32548', '34997'])
        ->and((float) ZipCode::find('32548')?->latitude)->toBe(30.4058);

    // Running it again changes nothing.
    $this->artisan('zips:import', ['file' => $file])->assertSuccessful();
    expect(ZipCode::count())->toBe(2);
});

it('ships the Florida ZIP file in the repository', function () {
    expect(base_path('database/data/florida-zip-centres.csv'))->toBeFile();
});

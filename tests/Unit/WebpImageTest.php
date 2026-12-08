<?php

use App\Support\Images\WebpImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('converts a PNG to WebP and never scales small images up', function () {
    Storage::fake('public');
    $png = UploadedFile::fake()->image('small.png', 640, 480);

    $path = WebpImage::store($png->getRealPath(), 'public', 'tests');

    expect($path)->toStartWith('tests/')->toEndWith('.webp');
    [$width, $height, $type] = getimagesizefromstring(Storage::disk('public')->get($path));
    expect([$width, $height, $type])->toBe([640, 480, IMAGETYPE_WEBP]);
});

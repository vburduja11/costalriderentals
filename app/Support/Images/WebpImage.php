<?php

namespace App\Support\Images;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

/**
 * Every image we keep is stored as WebP: smaller pages, same look. Photos are
 * scaled down (never up) to a width that is plenty for the site and the admin,
 * and EXIF data (GPS, camera) is dropped by re-encoding.
 */
final class WebpImage
{
    public const MAX_WIDTH = 1920;

    public const QUALITY = 80;

    /**
     * @param  string  $source  absolute path of the uploaded or sample file
     * @return string the stored path on the disk, e.g. "vehicles/01J….webp"
     */
    public static function store(string $source, string $disk, string $directory, int $maxWidth = self::MAX_WIDTH): string
    {
        $image = ImageManager::gd()->read($source)->orient()->scaleDown(width: $maxWidth);
        $path = trim($directory, '/').'/'.Str::ulid()->toBase32().'.webp';

        Storage::disk($disk)->put($path, (string) $image->toWebp(self::QUALITY), ['visibility' => 'public', 'mimetype' => 'image/webp']);

        return $path;
    }
}

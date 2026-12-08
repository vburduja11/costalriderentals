<?php

namespace App\Domain\Drivers;

use App\Enums\LicenseSide;
use App\Models\Driver;
use App\Models\LicenseImage;
use App\Models\ReservationHold;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use Throwable;

/**
 * License photos (spec I8): re-encoded to strip EXIF/GPS and anything hidden, encrypted with the app
 * key, and written under a random name to the private disk. Never public, never logged, never emailed.
 */
final class LicenseVault
{
    public const DISK = 'local';

    public const DIRECTORY = 'licenses';

    public const MAX_EDGE = 2400;

    public const MIN_EDGE = 400;

    /** Stores one side for a checkout. A new upload replaces the earlier one for the same driver and side. */
    public function storeForHold(UploadedFile $file, ReservationHold $hold, string $slot, LicenseSide $side): LicenseImage
    {
        $jpeg = $this->clean($file);
        $path = self::DIRECTORY.'/'.Str::ulid()->toBase32().'.enc';
        Storage::disk(self::DISK)->put($path, Crypt::encryptString($jpeg));

        return DB::transaction(function () use ($hold, $slot, $side, $path, $jpeg) {
            LicenseImage::where('reservation_hold_id', $hold->id)->where('slot', $slot)->where('side', $side)
                ->get()->each(fn (LicenseImage $old) => $this->destroy($old));

            return LicenseImage::create([
                'reservation_hold_id' => $hold->id, 'slot' => $slot, 'side' => $side,
                'disk' => self::DISK, 'path' => $path, 'mime' => 'image/jpeg',
                'size_bytes' => strlen($jpeg), 'sha256' => hash('sha256', $jpeg), 'uploaded_at' => now(),
            ]);
        });
    }

    /** Stores a photo straight onto a driver (staff uploads, demo data). */
    public function storeForDriver(string $imageBytes, Driver $driver, LicenseSide $side): LicenseImage
    {
        $jpeg = $this->cleanBytes($imageBytes);
        $path = self::DIRECTORY.'/'.Str::ulid()->toBase32().'.enc';
        Storage::disk(self::DISK)->put($path, Crypt::encryptString($jpeg));

        return LicenseImage::create([
            'driver_id' => $driver->id, 'side' => $side, 'disk' => self::DISK, 'path' => $path, 'mime' => 'image/jpeg',
            'size_bytes' => strlen($jpeg), 'sha256' => hash('sha256', $jpeg), 'uploaded_at' => now(),
        ]);
    }

    /** The decrypted JPEG bytes. Callers must check permission and log the view. */
    public function read(LicenseImage $image): string
    {
        if ($image->purged_at !== null) {
            throw new InvalidArgumentException('This license image was deleted.');
        }

        return Crypt::decryptString((string) Storage::disk($image->disk)->get($image->path));
    }

    /** Deletes the file and keeps the row as a record that a photo was reviewed (or removes a draft). */
    public function purge(LicenseImage $image): void
    {
        Storage::disk($image->disk)->delete($image->path);
        $image->update(['purged_at' => now()]);
    }

    /** Removes a checkout upload completely (file and row): replaced, or the driver was removed. */
    public function destroy(LicenseImage $image): void
    {
        Storage::disk($image->disk)->delete($image->path);
        $image->delete();
    }

    private function clean(UploadedFile $file): string
    {
        return $this->cleanBytes((string) $file->get());
    }

    private function cleanBytes(string $bytes): string
    {
        try {
            $image = ImageManager::gd()->read($bytes);
        } catch (Throwable) {
            throw new InvalidArgumentException('We couldn’t read that image. Please upload a JPG or PNG photo.');
        }
        if (min($image->width(), $image->height()) < self::MIN_EDGE) {
            throw new InvalidArgumentException('That photo is too small to read. Please take a closer, sharper photo.');
        }

        // Re-encoding drops EXIF (incl. GPS) and any data hidden in the original file.
        return (string) $image->scaleDown(self::MAX_EDGE, self::MAX_EDGE)->toJpeg(85);
    }
}

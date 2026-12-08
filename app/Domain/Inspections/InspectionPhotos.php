<?php

namespace App\Domain\Inspections;

use App\Enums\PhotoAngle;
use App\Models\Inspection;
use App\Models\InspectionDamage;
use App\Models\InspectionPhoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Inspection photos live on the private disk. Re-encoding drops EXIF (GPS) and anything
 * hidden in the original; staff see them through 10-minute signed links only.
 */
final class InspectionPhotos
{
    public const DISK = 'local';

    private const MAX_EDGE = 1600;

    public function store(Inspection $inspection, PhotoAngle $angle, string $bytes, ?InspectionDamage $damage = null): InspectionPhoto
    {
        if ($inspection->isCompleted()) {
            throw ValidationException::withMessages(['photos' => 'This inspection is finished and can not change.']);
        }
        try {
            $image = ImageManager::gd()->read($bytes)->orient();
        } catch (Throwable) {
            throw ValidationException::withMessages(['photos' => 'That photo could not be read. Please take it again.']);
        }

        $path = "inspections/{$inspection->reservation_id}/".Str::ulid().'.jpg';
        Storage::disk(self::DISK)->put($path, (string) $image->scaleDown(self::MAX_EDGE, self::MAX_EDGE)->toJpeg(82));

        // A walk-around angle keeps one photo: retaking replaces it.
        if ($angle !== PhotoAngle::Damage) {
            $inspection->photos()->where('angle', $angle)->get()->each(fn (InspectionPhoto $old) => $this->delete($old));
        }
        $photo = $inspection->photos()->create([
            'angle' => $angle, 'disk' => self::DISK, 'path' => $path, 'taken_at' => now(), 'inspection_damage_id' => $damage?->id,
        ]);
        if ($angle === PhotoAngle::Dashboard) {
            $inspection->update(['odometer_photo_path' => $path]);
        }
        $inspection->unsetRelation('photos');

        return $photo;
    }

    public function read(InspectionPhoto $photo): string
    {
        return (string) Storage::disk($photo->disk)->get($photo->path);
    }

    public function url(InspectionPhoto $photo): string
    {
        return URL::temporarySignedRoute('admin.inspection-photo', now()->addMinutes(10), ['photo' => $photo->id]);
    }

    public function delete(InspectionPhoto $photo): void
    {
        Storage::disk($photo->disk)->delete($photo->path);
        $photo->delete();
    }
}

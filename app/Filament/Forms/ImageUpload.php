<?php

namespace App\Filament\Forms;

use App\Support\Images\WebpImage;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** A public image field that converts every upload to WebP (JPEG, PNG, HEIC-free formats GD reads). */
final class ImageUpload
{
    public static function make(string $name, string $directory, string $disk = 'public'): FileUpload
    {
        return FileUpload::make($name)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->maxSize(12_288)
            ->disk($disk)
            ->directory($directory)
            ->visibility('public')
            ->helperText('JPEG, PNG or WebP. Saved as WebP automatically.')
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => WebpImage::store($file->getRealPath(), $disk, $directory));
    }
}

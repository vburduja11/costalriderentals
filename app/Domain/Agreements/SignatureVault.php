<?php

namespace App\Domain\Agreements;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Signature images: PNG from the signing pad, checked, encrypted and kept on the private disk.
 */
final class SignatureVault
{
    public const DISK = 'local';

    private const MAX_BYTES = 600_000;

    /** Decode and check a data:image/png;base64 URL. Returns the PNG bytes. */
    public function decode(string $dataUrl, string $field = 'signature'): string
    {
        $fail = fn (string $m) => throw ValidationException::withMessages([$field => $m]);

        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            $fail('Please sign in the box.');
        }
        $bytes = base64_decode(substr($dataUrl, 22), true);
        if ($bytes === false || strlen($bytes) > self::MAX_BYTES || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'image/png') {
            $fail('That signature could not be read. Please sign again.');
        }
        if (! $this->hasInk((string) $bytes)) {
            $fail('Please sign in the box.');
        }

        return (string) $bytes;
    }

    public function store(string $png): string
    {
        $path = 'signatures/'.Str::ulid().'.enc';
        Storage::disk(self::DISK)->put($path, Crypt::encryptString($png));

        return $path;
    }

    public function read(string $path): string
    {
        return Crypt::decryptString((string) Storage::disk(self::DISK)->get($path));
    }

    public function dataUrl(string $path): string
    {
        return 'data:image/png;base64,'.base64_encode($this->read($path));
    }

    /** An empty pad is a transparent or white rectangle: require some dark pixels. */
    private function hasInk(string $png): bool
    {
        $img = @imagecreatefromstring($png);
        if ($img === false) {
            return false;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        if ($w < 50 || $h < 20 || $w > 4000 || $h > 2000) {
            return false;
        }
        $ink = 0;
        $step = max(1, intdiv(min($w, $h), 100));
        for ($x = 0; $x < $w; $x += $step) {
            for ($y = 0; $y < $h; $y += $step) {
                $c = imagecolorsforindex($img, (int) imagecolorat($img, $x, $y));
                if ($c['alpha'] < 100 && ($c['red'] + $c['green'] + $c['blue']) < 450 && ++$ink >= 20) {
                    return true;
                }
            }
        }

        return false;
    }
}

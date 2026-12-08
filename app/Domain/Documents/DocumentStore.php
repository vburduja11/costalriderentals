<?php

namespace App\Domain\Documents;

use App\Enums\DocumentType;
use App\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Saves generated PDFs on the private disk with their SHA-256 (spec I7). */
final class DocumentStore
{
    public const DISK = 'local';

    public function save(Model $owner, DocumentType $type, string $bytes, ?string $number = null, ?int $userId = null): Document
    {
        $path = 'documents/'.now()->format('Y/m').'/'.Str::ulid().'.pdf';
        Storage::disk(self::DISK)->put($path, $bytes);
        $version = (int) Document::query()->where('documentable_type', $owner->getMorphClass())
            ->where('documentable_id', $owner->getKey())->where('type', $type)->max('version') + 1;

        return Document::query()->create([
            'documentable_type' => $owner->getMorphClass(),
            'documentable_id' => $owner->getKey(),
            'type' => $type,
            'number' => $number,
            'version' => $version,
            'disk' => self::DISK,
            'path' => $path,
            'sha256' => hash('sha256', $bytes),
            'size_bytes' => strlen($bytes),
            'generated_at' => now(),
            'generated_by' => $userId,
        ]);
    }

    public function read(Document $document): string
    {
        return (string) Storage::disk($document->disk)->get($document->path);
    }
}

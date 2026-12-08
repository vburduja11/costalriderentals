<?php

namespace App\Domain\Documents;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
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
            'reservation_id' => $owner instanceof Reservation ? $owner->getKey() : $owner->getAttribute('reservation_id'),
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

    /** The PDF's bytes. A file that went missing is printed again from its record and put back in place. */
    public function read(Document $document): string
    {
        $disk = Storage::disk($document->disk);
        if ($disk->exists($document->path)) {
            return (string) $disk->get($document->path);
        }

        $bytes = app(DocumentRebuilder::class)->bytes($document);
        $disk->put($document->path, $bytes);
        $document->forceFill(['sha256' => hash('sha256', $bytes), 'size_bytes' => strlen($bytes)])->save();
        Log::warning('Document file was missing and has been printed again.', ['document' => $document->public_id, 'type' => $document->type->value]);

        return $bytes;
    }
}

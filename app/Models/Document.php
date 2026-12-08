<?php

namespace App\Models;

use App\Enums\DocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A generated PDF on the private disk with its SHA-256 (spec I7).
 *
 * @property int $id
 * @property string $public_id
 * @property string $documentable_type
 * @property int $documentable_id
 * @property int|null $reservation_id
 * @property DocumentType $type
 * @property string|null $number
 * @property int $version
 * @property string $disk
 * @property string $path
 * @property string $sha256
 * @property int $size_bytes
 * @property CarbonImmutable $generated_at
 * @property int|null $generated_by
 * @property-read Reservation|null $reservation
 */
class Document extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'generated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function filename(): string
    {
        return ($this->number ?? $this->type->value).($this->version > 1 ? "-v{$this->version}" : '').'.pdf';
    }
}

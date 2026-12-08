<?php

namespace App\Models;

use App\Enums\LicenseSide;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One side of a license photo. The file is encrypted on the private disk (see LicenseVault).
 *
 * @property int $id
 * @property int|null $driver_id
 * @property int|null $reservation_hold_id
 * @property string|null $slot
 * @property LicenseSide $side
 * @property string $disk
 * @property string $path
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 * @property CarbonImmutable $uploaded_at
 * @property CarbonImmutable|null $purge_after
 * @property CarbonImmutable|null $purged_at
 * @property-read Driver|null $driver
 */
class LicenseImage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'side' => LicenseSide::class,
            'uploaded_at' => 'immutable_datetime',
            'purge_after' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return HasMany<LicenseImageView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(LicenseImageView::class);
    }
}

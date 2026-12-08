<?php

namespace App\Models;

use App\Enums\AddonUnitStatus;
use Database\Factories\AddonUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One physical item ("Seat #3"). Car seats expire.
 *
 * @property int $id
 * @property string $label
 * @property string|null $serial
 * @property AddonUnitStatus $status
 * @property Carbon|null $expires_on
 */
class AddonUnit extends Model
{
    /** @use HasFactory<AddonUnitFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'available'];

    protected function casts(): array
    {
        return ['status' => AddonUnitStatus::class, 'expires_on' => 'date'];
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}

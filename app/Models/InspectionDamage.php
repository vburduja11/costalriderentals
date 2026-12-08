<?php

namespace App\Models;

use App\Enums\DamageType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A mark on the damage diagram (paper page 3: left, right, front, rear) with its photos.
 *
 * @property int $id
 * @property int $inspection_id
 * @property string $view left, right, front, rear, top
 * @property float $x_pct
 * @property float $y_pct
 * @property DamageType $type
 * @property string|null $size
 * @property string|null $note
 * @property bool $is_new
 * @property int|null $charge_cents
 * @property-read Inspection $inspection
 * @property-read Collection<int, InspectionPhoto> $photos
 */
class InspectionDamage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => DamageType::class, 'x_pct' => 'float', 'y_pct' => 'float', 'is_new' => 'boolean', 'charge_cents' => 'integer'];
    }

    public function summary(): string
    {
        return trim($this->type->label().($this->size ? ", {$this->size}" : '').($this->note ? " · {$this->note}" : '').' · '.ucfirst($this->view));
    }

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /** @return HasMany<InspectionPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(InspectionPhoto::class);
    }
}

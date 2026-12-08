<?php

namespace App\Models;

use Database\Factories\DeliveryZoneFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A distance ring from the office, with fees each way (Policy 26).
 *
 * @property int $id
 * @property string $name
 * @property string|null $areas
 * @property string $min_miles
 * @property string|null $max_miles
 * @property int|null $delivery_fee_cents
 * @property int|null $collection_fee_cents
 * @property int|null $after_hours_fee_cents
 * @property bool $quote_only
 * @property bool $is_active
 * @property-read Collection<int, DeliveryZoneZip> $zips
 */
class DeliveryZone extends Model
{
    /** @use HasFactory<DeliveryZoneFactory> */
    use HasFactory, LogsActivity;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'quote_only' => false, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'delivery_fee_cents' => 'integer',
            'collection_fee_cents' => 'integer',
            'after_hours_fee_cents' => 'integer',
            'quote_only' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<DeliveryZoneZip, $this> */
    public function zips(): HasMany
    {
        return $this->hasMany(DeliveryZoneZip::class);
    }

    public function distanceLabel(): string
    {
        $min = rtrim(rtrim((string) $this->min_miles, '0'), '.');

        if ($this->max_miles === null) {
            return "{$min} mi +";
        }

        return $min.'–'.rtrim(rtrim((string) $this->max_miles, '0'), '.').' mi';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

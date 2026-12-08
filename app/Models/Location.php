<?php

namespace App\Models;

use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A pickup / return place (office, airport, hotel, any address, quote-only).
 *
 * @property int $id
 * @property LocationType $type
 * @property string $name
 * @property string|null $zip
 * @property string|null $latitude
 * @property string|null $longitude
 * @property LocationFeeType $fee_type
 * @property int|null $delivery_fee_cents
 * @property int|null $collection_fee_cents
 * @property bool $shown_online
 * @property bool $is_active
 */
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory, LogsActivity;

    protected $guarded = ['id'];

    protected $attributes = ['state' => 'FL', 'shown_online' => true, 'is_active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'type' => LocationType::class,
            'fee_type' => LocationFeeType::class,
            'delivery_fee_cents' => 'integer',
            'collection_fee_cents' => 'integer',
            'shown_online' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

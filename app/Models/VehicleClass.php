<?php

namespace App\Models;

use Database\Factories\VehicleClassFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * What customers book ("Minivan"). Deposit is Policy 8, age override Policy 1.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int $seats
 * @property int $bags
 * @property int $doors
 * @property int $daily_rate_cents
 * @property int|null $weekly_rate_cents
 * @property int|null $deposit_cents
 * @property int|null $min_driver_age
 * @property bool $is_active
 * @property bool $shown_online
 */
class VehicleClass extends Model
{
    /** @use HasFactory<VehicleClassFactory> */
    use HasFactory, LogsActivity;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'shown_online' => true, 'sort' => 0, 'bags' => 0, 'doors' => 4];

    protected function casts(): array
    {
        return [
            'daily_rate_cents' => 'integer',
            'weekly_rate_cents' => 'integer',
            'deposit_cents' => 'integer',
            'min_driver_age' => 'integer',
            'seats' => 'integer',
            'is_active' => 'boolean',
            'shown_online' => 'boolean',
        ];
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** Spec: weekly null = 7 × daily. */
    public function weeklyRateCents(): int
    {
        return $this->weekly_rate_cents ?? 7 * $this->daily_rate_cents;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

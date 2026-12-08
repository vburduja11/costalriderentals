<?php

namespace App\Models;

use App\Enums\AddonPricingModel;
use App\Enums\AddonUnitStatus;
use Carbon\CarbonInterface;
use Database\Factories\AddonFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An extra (car seat, cooler). Price and pricing model are Policy 25.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $icon
 * @property string $tone
 * @property AddonPricingModel|null $pricing_model
 * @property int|null $price_cents
 * @property int|null $max_charge_cents
 * @property int $max_per_reservation
 * @property bool $tracks_units
 * @property bool $is_active
 * @property-read Collection<int, AddonUnit> $units
 */
class Addon extends Model
{
    /** @use HasFactory<AddonFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = [
        'icon' => 'gift', 'tone' => 'teal', 'max_per_reservation' => 1, 'tracks_units' => true,
        'taxable' => true, 'shown_online' => true, 'is_active' => true, 'sort' => 0,
    ];

    protected function casts(): array
    {
        return [
            'pricing_model' => AddonPricingModel::class,
            'price_cents' => 'integer',
            'max_charge_cents' => 'integer',
            'max_per_reservation' => 'integer',
            'tracks_units' => 'boolean',
            'taxable' => 'boolean',
            'shown_online' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AddonUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(AddonUnit::class);
    }

    /** Units that exist for renting (not retired). */
    public function countedUnits(): int
    {
        return $this->units->where('status', '!==', AddonUnitStatus::Retired)->count();
    }

    /**
     * Units free on a day: available and not expired. Units booked on reservations
     * are subtracted once bookings exist (phase 3, AvailabilityService).
     */
    public function freeUnitsOn(CarbonInterface $day): int
    {
        return $this->units
            ->filter(fn (AddonUnit $u) => $u->status === AddonUnitStatus::Available
                && ($u->expires_on === null || $u->expires_on->gte($day->copy()->startOfDay())))
            ->count();
    }

    /** @param  Builder<Addon>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

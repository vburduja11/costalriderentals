<?php

namespace App\Models;

use Database\Factories\VehicleClassFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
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
 * @property string $transmission
 * @property string|null $description
 * @property string|null $image_path
 * @property int $sort
 * @property int $daily_rate_cents
 * @property int|null $weekly_rate_cents
 * @property int|null $deposit_cents
 * @property int|null $min_driver_age
 * @property bool $is_active
 * @property bool $shown_online
 * @property-read Vehicle|null $showcase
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

    /**
     * The newest car of this type: the customer site shows it as "Toyota Sienna · 2024 · or similar".
     *
     * @return HasOne<Vehicle, $this>
     */
    public function showcase(): HasOne
    {
        return $this->hasOne(Vehicle::class)->ofMany(['year' => 'max', 'id' => 'max']);
    }

    /**
     * Types customers can book online, in the admin's order.
     *
     * @param  Builder<VehicleClass>  $query
     */
    public function scopeBookable(Builder $query): void
    {
        $query->where('is_active', true)->where('shown_online', true)->orderBy('sort')->orderBy('name');
    }

    /** "Toyota Sienna", or the type name when there is no car yet. */
    public function displayTitle(): string
    {
        return $this->showcase ? "{$this->showcase->make} {$this->showcase->model}" : $this->name;
    }

    /** "2024 · or similar". */
    public function displaySubtitle(): string
    {
        return $this->showcase ? "{$this->showcase->year} · or similar" : 'or similar';
    }

    /** The type photo set in admin, else the showcase car's main photo. */
    public function photoUrl(): ?string
    {
        if ($this->image_path) {
            return Storage::disk('public')->url($this->image_path);
        }

        return $this->showcase?->primaryPhotoUrl();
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

<?php

namespace App\Models;

use App\Enums\AddonPricingModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $reservation_id
 * @property int $addon_id
 * @property int $quantity
 * @property AddonPricingModel|null $pricing_model
 * @property int|null $unit_price_cents
 * @property int|null $total_cents
 */
class ReservationAddon extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pricing_model' => AddonPricingModel::class, 'quantity' => 'integer', 'unit_price_cents' => 'integer', 'total_cents' => 'integer'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Addon, $this> */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}

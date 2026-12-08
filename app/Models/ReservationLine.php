<?php

namespace App\Models;

use App\Domain\Booking\LineKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $reservation_id
 * @property LineKind $kind
 * @property string $description
 * @property float $quantity
 * @property int|null $unit_cents
 * @property int $amount_cents
 * @property bool $taxable
 * @property int|null $addon_id
 */
class ReservationLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kind' => LineKind::class, 'quantity' => 'float', 'unit_cents' => 'integer', 'amount_cents' => 'integer', 'taxable' => 'boolean'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}

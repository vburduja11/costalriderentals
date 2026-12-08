<?php

namespace App\Models;

use App\Enums\VehicleCostType;
use Database\Factories\VehicleCostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Service record or running cost, for "Money from this car".
 *
 * @property int $id
 * @property VehicleCostType $type
 * @property int $amount_cents
 * @property Carbon $incurred_on
 * @property string|null $vendor
 * @property int|null $odometer
 * @property string|null $notes
 * @property int|null $created_by
 */
class VehicleCost extends Model
{
    /** @use HasFactory<VehicleCostFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => VehicleCostType::class, 'amount_cents' => 'integer', 'incurred_on' => 'date', 'odometer' => 'integer'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}

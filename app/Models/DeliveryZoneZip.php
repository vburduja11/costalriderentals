<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Staff force a ZIP into a zone, whatever its distance.
 *
 * @property string $zip
 */
class DeliveryZoneZip extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }
}

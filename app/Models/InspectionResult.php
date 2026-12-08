<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $inspection_id
 * @property int $inspection_item_id
 * @property string $result ok, issue, na (checks); good, fair, poor (conditions)
 * @property string|null $remarks
 * @property int $recondition_cents
 * @property-read InspectionItem $item
 */
class InspectionResult extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recondition_cents' => 'integer'];
    }

    /** @return BelongsTo<InspectionItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InspectionItem::class, 'inspection_item_id');
    }
}

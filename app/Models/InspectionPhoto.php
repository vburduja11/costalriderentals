<?php

namespace App\Models;

use App\Enums\PhotoAngle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A photo kept on the private disk (never public). Served to staff through short signed links.
 *
 * @property int $id
 * @property int $inspection_id
 * @property int|null $inspection_damage_id
 * @property PhotoAngle $angle
 * @property string $disk
 * @property string $path
 * @property string|null $compare_result same or new_damage (return only)
 * @property CarbonImmutable $taken_at
 * @property-read Inspection $inspection
 */
class InspectionPhoto extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['angle' => PhotoAngle::class, 'taken_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Inspection, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}

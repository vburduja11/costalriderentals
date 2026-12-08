<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Opening hours for one weekday (0 = Sunday), Policy 20. Times are Central, "HH:MM".
 *
 * @property int $weekday
 * @property string|null $opens_at
 * @property string|null $closes_at
 * @property bool $is_closed
 */
class BusinessHour extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_closed' => 'boolean'];
    }
}

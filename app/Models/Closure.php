<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A day the office is closed (holiday, storm).
 *
 * @property int $id
 * @property Carbon $date
 * @property string $reason
 */
class Closure extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}

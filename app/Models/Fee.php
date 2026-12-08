<?php

namespace App\Models;

use App\Enums\FeePer;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A fixed surcharge on every rental, e.g. a per-day government surcharge (Policy 13).
 *
 * @property int $id
 * @property string $key
 * @property string $label
 * @property int $amount_cents
 * @property FeePer $per
 * @property bool $taxable
 * @property bool $is_active
 */
class Fee extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'taxable' => false, 'sort' => 0];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'per' => FeePer::class, 'taxable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A sales tax (Policy 13). rate_bps is basis points: 600 = 6%.
 *
 * @property int $id
 * @property string $name
 * @property int $rate_bps
 * @property list<string>|null $applies_to line kinds; null = every taxable line
 * @property bool $is_active
 */
class TaxRate extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['rate_bps' => 'integer', 'applies_to' => 'array', 'is_active' => 'boolean'];
    }

    public function percentLabel(): string
    {
        return rtrim(rtrim(number_format($this->rate_bps / 100, 2), '0'), '.').'%';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

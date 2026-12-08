<?php

namespace App\Models;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Read values through App\Domain\Settings\Policy, not this model directly.
 *
 * @property int $id
 * @property string $group
 * @property string $key
 * @property int|null $policy_number
 * @property string $label
 * @property string|null $help
 * @property string $type
 * @property mixed $value
 * @property SettingStatus $status
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $updated_by
 */
class Setting extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => Policy::flush());
        static::deleted(fn () => Policy::flush());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'json',
            'status' => SettingStatus::class,
            'policy_number' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['value', 'status', 'approved_by'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

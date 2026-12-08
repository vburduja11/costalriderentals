<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every time staff open a license photo (spec I8). Never updated.
 *
 * @property int $id
 * @property int $license_image_id
 * @property int $user_id
 * @property CarbonImmutable $viewed_at
 * @property string|null $ip
 * @property string|null $user_agent
 * @property-read User $user
 */
class LicenseImageView extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['viewed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

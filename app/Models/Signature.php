<?php

namespace App\Models;

use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One signature or set of initials, shared by agreements, inspections and extensions (spec I3).
 * Rows are never updated or deleted: a correction means a new agreement version.
 *
 * @property int $id
 * @property string $signable_type
 * @property int $signable_id
 * @property SignatureRole $role
 * @property string $kind full or initials
 * @property string $signer_name
 * @property int|null $customer_id
 * @property int|null $driver_id
 * @property int|null $user_id
 * @property string|null $image_path
 * @property SignatureChannel $channel
 * @property CarbonImmutable $signed_at
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string|null $device_label
 * @property string $document_hash
 * @property string $consent_text
 * @property-read User|null $user
 */
class Signature extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Signatures can not be changed. Void the agreement and reissue it.'));
        static::deleting(fn () => throw new LogicException('Signatures can not be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'role' => SignatureRole::class,
            'channel' => SignatureChannel::class,
            'signed_at' => 'immutable_datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function signable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

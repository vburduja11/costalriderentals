<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $reservation_id
 * @property string $mailable
 * @property string $to
 * @property string $subject
 * @property string $status
 * @property string|null $error
 * @property string|null $message_id
 * @property string|null $html
 * @property CarbonImmutable $created_at
 */
class EmailLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function label(): string
    {
        return (string) preg_replace('/(?<!^)([A-Z])/', ' $1', $this->mailable);
    }

    /**
     * Spec I8 retention: email logs are kept one year.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where('created_at', '<', now()->subYear());
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The webhook inbox (spec I3). The unique event id makes handling safe to repeat.
 *
 * @property int $id
 * @property string $stripe_event_id
 * @property string $type
 * @property string|null $api_version
 * @property bool $livemode
 * @property array<string, mixed> $payload
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 * @property int $attempts
 * @property string|null $last_error
 */
class StripeEvent extends Model
{
    use MassPrunable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'livemode' => 'boolean',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** The Stripe object the event is about, e.g. the PaymentIntent. */
    public function objectId(): ?string
    {
        $id = data_get($this->payload, 'data.object.id');

        return is_string($id) ? $id : null;
    }

    /**
     * Spec I8 retention: webhook payloads are kept 90 days (Stripe keeps its own record).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where('received_at', '<', now()->subDays(90))->whereNotNull('processed_at');
    }
}

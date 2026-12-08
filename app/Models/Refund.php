<?php

namespace App\Models;

use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Observers\MoneyEmailObserver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $payment_id
 * @property int $reservation_id
 * @property string|null $stripe_refund_id
 * @property int $amount_cents
 * @property RefundReason $reason
 * @property string|null $note
 * @property RefundStatus $status
 * @property string|null $failure_message
 * @property int|null $requested_by
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable $created_at
 * @property-read Payment $payment
 * @property-read Reservation $reservation
 * @property-read User|null $requester
 */
#[ObservedBy(MoneyEmailObserver::class)]
class Refund extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reason' => RefundReason::class,
            'status' => RefundStatus::class,
            'amount_cents' => 'integer',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'amount_cents', 'reason', 'note', 'processed_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

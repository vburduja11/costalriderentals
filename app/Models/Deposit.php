<?php

namespace App\Models;

use App\Enums\DepositStatus;
use App\Observers\MoneyEmailObserver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The security deposit hold on the renter's card (a manual-capture PaymentIntent).
 *
 * @property int $id
 * @property int $reservation_id
 * @property int|null $payment_id
 * @property int $amount_cents
 * @property DepositStatus $status
 * @property CarbonImmutable|null $place_at
 * @property CarbonImmutable|null $held_at
 * @property CarbonImmutable|null $expires_at
 * @property int $captured_cents
 * @property int $released_cents
 * @property CarbonImmutable|null $settled_at
 * @property string|null $note
 * @property int|null $replaces_deposit_id
 * @property int|null $settled_by
 * @property-read Reservation $reservation
 * @property-read Payment|null $payment
 * @property-read Deposit|null $replaces
 */
#[ObservedBy(MoneyEmailObserver::class)]
class Deposit extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => DepositStatus::class,
            'amount_cents' => 'integer',
            'captured_cents' => 'integer',
            'released_cents' => 'integer',
            'place_at' => 'immutable_datetime',
            'held_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
        ];
    }

    /** What can still be kept from the hold. */
    public function capturableCents(): int
    {
        return $this->status->isOnCard() ? max(0, $this->amount_cents - $this->captured_cents) : 0;
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Deposit, $this> */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'replaces_deposit_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'amount_cents', 'captured_cents', 'released_cents', 'expires_at', 'note'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}

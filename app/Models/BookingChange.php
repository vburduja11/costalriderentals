<?php

namespace App\Models;

use App\Enums\BookingChangeStatus;
use App\Enums\BookingChangeType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A change the renter asked for in Manage My Booking. Changes that cost more wait for the
 * payment; the booking changes only when it succeeds (and the car is still free).
 *
 * @property int $id
 * @property int $reservation_id
 * @property BookingChangeType $type
 * @property array<string, mixed> $payload
 * @property int $old_total_cents
 * @property int $new_total_cents
 * @property int $difference_cents
 * @property BookingChangeStatus $status
 * @property int|null $payment_id
 * @property CarbonImmutable|null $applied_at
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property-read Reservation $reservation
 * @property-read Payment|null $payment
 */
class BookingChange extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => BookingChangeType::class, 'status' => BookingChangeStatus::class, 'payload' => 'array',
            'old_total_cents' => 'integer', 'new_total_cents' => 'integer', 'difference_cents' => 'integer',
            'applied_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['type', 'status', 'difference_cents', 'payload', 'note'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

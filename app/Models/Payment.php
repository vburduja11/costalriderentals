<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One Stripe PaymentIntent (spec I3). Never holds a full card number.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int|null $customer_id
 * @property PaymentPurpose $purpose
 * @property string|null $stripe_payment_intent_id
 * @property string|null $stripe_payment_method_id
 * @property string|null $stripe_charge_id
 * @property string|null $card_brand
 * @property string|null $card_last4
 * @property int|null $card_exp_month
 * @property int|null $card_exp_year
 * @property string|null $card_funding
 * @property int $amount_cents
 * @property int $captured_cents
 * @property int $refunded_cents
 * @property string $capture_method
 * @property PaymentStatus $status
 * @property Carbon|null $capture_before
 * @property bool $extended_authorization
 * @property bool $card_saved
 * @property string|null $failure_code
 * @property string|null $failure_message
 * @property string|null $receipt_number
 * @property Carbon|null $paid_at
 * @property string $idempotency_key
 * @property-read Reservation $reservation
 * @property-read Customer|null $customer
 * @property-read Deposit|null $deposit
 * @property-read Collection<int, Refund> $refunds
 * @property PaymentMethod $method
 * @property bool $is_deposit_card
 * @property int|null $received_by
 * @property string|null $note
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read User|null $receiver
 */
class Payment extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purpose' => PaymentPurpose::class,
            'method' => PaymentMethod::class,
            'is_deposit_card' => 'boolean',
            'card_saved' => 'boolean',
            'voided_at' => 'datetime',
            'status' => PaymentStatus::class,
            'amount_cents' => 'integer',
            'captured_cents' => 'integer',
            'refunded_cents' => 'integer',
            'capture_before' => 'datetime',
            'paid_at' => 'datetime',
            'extended_authorization' => 'boolean',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isCash(): bool
    {
        return $this->method === PaymentMethod::Cash;
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasOne<Deposit, $this> */
    public function deposit(): HasOne
    {
        return $this->hasOne(Deposit::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** What can still be refunded from this payment. */
    public function refundableCents(): int
    {
        return max(0, $this->captured_cents - $this->refunded_cents - (int) $this->refunds()->where('status', 'pending')->sum('amount_cents'));
    }

    public function cardLabel(): ?string
    {
        if ($this->isCash()) {
            return 'Cash';
        }

        return $this->card_last4 === null ? null : ucfirst($this->card_brand ?? 'Card').' •••• '.$this->card_last4;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'amount_cents', 'captured_cents', 'refunded_cents', 'receipt_number'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}

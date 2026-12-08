<?php

namespace App\Models;

use App\Enums\AgreementStatus;
use App\Enums\InspectionType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPlan;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Observers\ReservationObserver;
use App\Support\Money;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A booking. Prices and policy values are snapshots taken when it was made.
 *
 * @property int $id
 * @property string $number
 * @property string $public_id
 * @property int|null $customer_id
 * @property int $vehicle_class_id
 * @property int|null $vehicle_id
 * @property ReservationStatus $status
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 * @property ReservationSource $source
 * @property int $billable_days
 * @property int $daily_rate_cents
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property int $paid_cents
 * @property int $refunded_cents
 * @property int $balance_cents
 * @property int $deposit_cents
 * @property PaymentPlan|null $payment_plan
 * @property Carbon|null $payment_expires_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reminder_sent_at
 * @property string|null $cancellation_reason
 * @property string|null $internal_notes
 * @property array<string, mixed>|null $checkout_details renter and drivers as typed online (encrypted)
 * @property bool $sms_opt_in
 * @property-read Customer|null $customer
 * @property-read VehicleClass $vehicleClass
 * @property-read Location|null $pickupPlace
 * @property-read Location|null $returnPlace
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, ReservationLine> $lines
 * @property-read Collection<int, ReservationAddon> $addons
 * @property-read Collection<int, Agreement> $agreements
 * @property-read Collection<int, Inspection> $inspections
 * @property-read Collection<int, Deposit> $deposits
 * @property-read Collection<int, Refund> $refunds
 * @property-read Collection<int, BookingChange> $bookingChanges
 * @property-read Collection<int, DeliveryJob> $deliveryJobs
 * @property-read User|null $creator
 * @property array<string, mixed>|null $pickup_address
 * @property array<string, mixed>|null $return_address
 * @property int|null $pickup_zone_id
 * @property int|null $return_zone_id
 * @property int|null $checked_out_by
 * @property int|null $checked_in_by
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon|null $checked_out_at
 * @property Carbon|null $checked_in_at
 * @property int|null $pickup_override_by
 * @property Carbon|null $pickup_override_at
 * @property int|null $pickup_override_owed_cents
 * @property string|null $pickup_override_reason
 * @property-read User|null $pickupOverrider
 * @property int|null $cards_confirmed_by
 * @property Carbon|null $cards_confirmed_at
 * @property int|null $cards_confirmed_count
 */
#[ObservedBy(ReservationObserver::class)]
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, HasUlids, LogsActivity, SoftDeletes;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'source' => ReservationSource::class,
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'pickup_override_at' => 'datetime',
            'pickup_override_owed_cents' => 'integer',
            'cards_confirmed_at' => 'datetime',
            'cards_confirmed_count' => 'integer',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'pickup_address' => 'array',
            'return_address' => 'array',
            'policy_snapshot' => 'array',
            'payment_plan' => PaymentPlan::class,
            'payment_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'checkout_details' => 'encrypted:array',
            'sms_opt_in' => 'boolean',
            'total_cents' => 'integer',
            'tax_cents' => 'integer',
            'paid_cents' => 'integer',
            'balance_cents' => 'integer',
            'deposit_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pickupOverrider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pickup_override_by');
    }

    /** The owner let the car go out with money owed, and the balance has not grown since. */
    public function pickupOverrideCovers(): bool
    {
        return $this->pickup_override_at !== null && $this->balance_cents <= (int) $this->pickup_override_owed_cents;
    }

    /** What stops the keys going out for money: null when the pickup may start. */
    public function pickupBalanceBlock(): ?string
    {
        if ($this->balance_cents <= 0 || $this->pickupOverrideCovers()) {
            return null;
        }

        return 'Balance '.Money::format($this->balance_cents).' due. Take the payment before the car goes out.';
    }

    /**
     * The different cards that paid for this booking or hold its deposit ("Visa •••• 4242").
     *
     * @return list<string>
     */
    public function cardsUsed(): array
    {
        $labels = $this->payments()->where('method', PaymentMethod::Card)->whereNull('voided_at')->whereNotNull('card_last4')
            ->where(fn ($q) => $q->where('status', PaymentStatus::Succeeded)
                ->orWhere(fn ($d) => $d->where('purpose', PaymentPurpose::DepositHold)->where('status', PaymentStatus::RequiresCapture)))
            ->orderBy('id')->get()->map(fn (Payment $p) => (string) $p->cardLabel())->unique()->values();

        return array_values($labels->all());
    }

    /** More than one card: staff must check every card is in the renter's or a listed driver's name. */
    public function cardNamesToCheck(): bool
    {
        $count = count($this->cardsUsed());

        return $count > 1 && (int) $this->cards_confirmed_count < $count;
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function pickupPlace(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'pickup_location_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function returnPlace(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'return_location_id');
    }

    /** @return HasMany<ReservationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ReservationLine::class)->orderBy('sort');
    }

    /** @return BelongsToMany<Driver, $this> */
    public function drivers(): BelongsToMany
    {
        return $this->belongsToMany(Driver::class, 'reservation_drivers')->withPivot(['role', 'fee_cents'])->withTimestamps();
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasOne<ReservationHold, $this> */
    public function hold(): HasOne
    {
        return $this->hasOne(ReservationHold::class);
    }

    /** @return HasMany<ReservationAddon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(ReservationAddon::class);
    }

    /**
     * Bookings that keep a car busy and overlap the window, with the turnaround buffer
     * after each rental: busy from pickup until return + buffer.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $from, \DateTimeInterface $until, int $bufferMinutes = 0): void
    {
        $query->whereIn('status', ReservationStatus::blockingValues())
            ->where('pickup_at', '<', Carbon::instance($until)->addMinutes($bufferMinutes))
            ->where('return_at', '>', Carbon::instance($from)->subMinutes($bufferMinutes));
    }

    /** @return HasMany<Deposit, $this> */
    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** @return HasMany<BookingChange, $this> */
    public function bookingChanges(): HasMany
    {
        return $this->hasMany(BookingChange::class);
    }

    /** The deposit that is scheduled or still blocking money on the card. */
    /** @return HasMany<DeliveryJob, $this> */
    public function deliveryJobs(): HasMany
    {
        return $this->hasMany(DeliveryJob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activeDeposit(): ?Deposit
    {
        return $this->deposits()->whereIn('status', ['scheduled', 'held', 'renewing'])->latest('id')->first();
    }

    /** @return HasMany<Inspection, $this> */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    public function inspection(InspectionType $type): ?Inspection
    {
        return $this->inspections()->where('type', $type)->first();
    }

    /** @return HasMany<Agreement, $this> */
    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }

    /** The agreement in force: the newest one that is not voided. */
    public function currentAgreement(): ?Agreement
    {
        return $this->agreements()->where('status', '!=', AgreementStatus::Voided)->latest('version')->first();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges()
            ->logExcept(['policy_snapshot', 'checkout_details']);
    }
}

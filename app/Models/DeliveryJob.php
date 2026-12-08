<?php

namespace App\Models;

use App\Enums\DeliveryJobKind;
use App\Enums\DeliveryJobStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Taking a car to the renter (delivery) or fetching it back (collection). Kept in step with
 * the booking by SyncDeliveryJobs; staff assign a driver and mark it done.
 *
 * @property int $id
 * @property int $reservation_id
 * @property DeliveryJobKind $kind
 * @property CarbonImmutable $scheduled_at
 * @property array<string, mixed>|null $address
 * @property int|null $zone_id
 * @property int|null $assigned_to
 * @property DeliveryJobStatus $status
 * @property CarbonImmutable|null $completed_at
 * @property int|null $completed_by
 * @property string|null $notes
 * @property-read Reservation $reservation
 * @property-read User|null $assignee
 * @property-read DeliveryZone|null $zone
 */
class DeliveryJob extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => DeliveryJobKind::class,
            'status' => DeliveryJobStatus::class,
            'scheduled_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'address' => 'array',
        ];
    }

    public function addressLine(): string
    {
        $a = $this->address ?? [];

        return trim(implode(', ', array_filter([(string) ($a['line1'] ?? ''), (string) ($a['zip'] ?? '')])));
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'assigned_to', 'scheduled_at', 'notes'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

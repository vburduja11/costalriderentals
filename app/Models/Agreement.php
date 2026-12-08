<?php

namespace App\Models;

use App\Enums\AgreementStatus;
use App\Enums\SignatureChannel;
use App\Enums\SignatureRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The rental agreement for one reservation (RA-10458). The page-1 data and the exact
 * terms are frozen at signing and hashed; the hash prints on the PDF.
 *
 * @property int $id
 * @property string $public_id
 * @property int $reservation_id
 * @property string $number
 * @property int $version
 * @property int $agreement_template_id
 * @property AgreementStatus $status
 * @property array<string, mixed>|null $data_snapshot
 * @property string|null $terms_snapshot
 * @property string|null $content_hash
 * @property string|null $sent_via
 * @property CarbonImmutable|null $sent_at
 * @property int|null $sent_by
 * @property CarbonImmutable|null $opened_at
 * @property SignatureChannel|null $signed_channel
 * @property CarbonImmutable|null $signed_at
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property int|null $voided_by
 * @property int|null $document_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Reservation $reservation
 * @property-read AgreementTemplate $template
 * @property-read Document|null $document
 * @property-read User|null $sender
 * @property-read User|null $creator
 * @property-read Collection<int, Signature> $signatures
 * @property-read Collection<int, AgreementInitial> $initials
 */
class Agreement extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'status' => AgreementStatus::class,
            'signed_channel' => SignatureChannel::class,
            'data_snapshot' => 'array',
            'sent_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function isSigned(): bool
    {
        return $this->status === AgreementStatus::Signed;
    }

    public function isOpen(): bool
    {
        return $this->status === AgreementStatus::ReadyToSign;
    }

    public function signature(SignatureRole $role): ?Signature
    {
        return $this->signatures->first(fn (Signature $s) => $s->role === $role && $s->kind === 'full');
    }

    /**
     * Where it stands, as the list and detail show it.
     *
     * @return array{label: string, tone: string, icon: string}
     */
    public function stage(): array
    {
        return match (true) {
            $this->status === AgreementStatus::Voided => ['label' => 'Voided', 'tone' => 'neutral', 'icon' => 'heroicon-o-no-symbol'],
            $this->isSigned() => ['label' => 'Signed '.$this->signed_at?->tz((string) config('app.timezone'))->format('M j'), 'tone' => 'success', 'icon' => 'heroicon-o-check-circle'],
            $this->opened_at !== null => ['label' => 'Opened, not signed', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
            $this->sent_at !== null => ['label' => 'Sent, not opened', 'tone' => 'info', 'icon' => 'heroicon-o-information-circle'],
            default => ['label' => 'Not sent', 'tone' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
        };
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<AgreementTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AgreementTemplate::class, 'agreement_template_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphMany<Signature, $this> */
    public function signatures(): MorphMany
    {
        return $this->morphMany(Signature::class, 'signable');
    }

    /** @return HasMany<AgreementInitial, $this> */
    public function initials(): HasMany
    {
        return $this->hasMany(AgreementInitial::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        // The snapshot holds the renter's details: log what happened, not the contents.
        return LogOptions::defaults()->logOnly(['status', 'sent_at', 'opened_at', 'signed_at', 'signed_channel', 'voided_at', 'void_reason', 'content_hash'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}

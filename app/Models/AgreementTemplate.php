<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One version of the agreement terms. Needs the owner's (and their lawyer's) approval.
 *
 * Body keys: terms (list of number, title, summary, body, pending), acknowledgements
 * (list of key, text), florida_note, law_enforcement_notice, estimate_note, consent_text.
 *
 * @property int $id
 * @property string $version
 * @property string $title
 * @property array{terms: list<array{number: int, title: string, summary: string, body: string, pending: bool}>, acknowledgements: list<array{key: string, text: string}>, florida_note: string, law_enforcement_notice: string, estimate_note: string, consent_text: string} $body
 * @property CarbonImmutable|null $effective_from
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property bool $is_active
 * @property-read User|null $approver
 */
class AgreementTemplate extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'effective_from' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function active(): ?self
    {
        return self::query()->where('is_active', true)->latest('id')->first();
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /** @return list<array{number: int, title: string, summary: string, body: string, pending: bool}> */
    public function terms(): array
    {
        return $this->body['terms'];
    }

    /** @return array<string, string> acknowledgement key => text, in order */
    public function acknowledgements(): array
    {
        return array_column($this->body['acknowledgements'], 'text', 'key');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

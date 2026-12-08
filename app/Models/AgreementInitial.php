<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agreement_id
 * @property string $term_key term_1 … term_10 or ack_*
 * @property int $signature_id
 * @property CarbonImmutable $initialed_at
 * @property-read Signature $signature
 */
class AgreementInitial extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['initialed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Signature, $this> */
    public function signature(): BelongsTo
    {
        return $this->belongsTo(Signature::class);
    }
}

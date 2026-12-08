<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gap-tolerant, never-repeating numbers (spec I3): the row is read with a lock,
 * so two requests can't take the same value.
 *
 * @property string $key
 * @property int|null $year
 * @property int $next_value
 */
class NumberSequence extends Model
{
    protected $guarded = ['id'];

    public static function take(string $key, ?int $year, int $start): int
    {
        return DB::transaction(function () use ($key, $year, $start) {
            $row = self::query()->where('key', $key)->where('year', $year)->lockForUpdate()->first();
            if ($row === null) {
                // A unique (key, year) index stops two first-time creators; the loser retries on the new row.
                try {
                    self::query()->create(['key' => $key, 'year' => $year, 'next_value' => $start + 1]);

                    return $start;
                } catch (UniqueConstraintViolationException) {
                    $row = self::query()->where('key', $key)->where('year', $year)->lockForUpdate()->firstOrFail();
                }
            }
            $value = $row->next_value;
            $row->update(['next_value' => $value + 1]);

            return $value;
        });
    }
}

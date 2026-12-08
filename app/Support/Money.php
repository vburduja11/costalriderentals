<?php

namespace App\Support;

/** Money is whole US cents everywhere (spec I2). These helpers only convert for people. */
final class Money
{
    /** "$1,234.50"; whole dollars drop the cents when $short ("$129"). */
    public static function format(?int $cents, bool $short = false): string
    {
        if ($cents === null) {
            return '—';
        }

        $dollars = $cents / 100;

        return '$'.number_format($dollars, $short && $cents % 100 === 0 ? 0 : 2);
    }

    /** "$3.5k" for chart labels. */
    public static function compact(int $cents): string
    {
        $dollars = $cents / 100;

        return $dollars >= 1000 ? '$'.rtrim(rtrim(number_format($dollars / 1000, 1), '0'), '.').'k' : self::format($cents, short: true);
    }

    /** "12.50" for a form field. */
    public static function toInput(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, '.', '');
    }

    /** "12.5", "$1,200", 12 → cents. Empty → null. */
    public static function toCents(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        $clean = str_replace([',', '$', ' '], '', (string) $value);

        return (int) round(((float) $clean) * 100);
    }
}

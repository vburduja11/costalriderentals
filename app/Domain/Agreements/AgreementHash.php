<?php

namespace App\Domain\Agreements;

/**
 * SHA-256 of the frozen data and terms. Keys are sorted first, so the hash can be
 * checked again from the stored copy (MySQL's JSON type does not keep key order).
 */
final class AgreementHash
{
    /** @param  array<string, mixed>  $data */
    public static function of(array $data, string $terms): string
    {
        return hash('sha256', self::canonical($data)."\n".$terms);
    }

    /** @param  array<array-key, mixed>  $data */
    public static function canonical(array $data): string
    {
        return json_encode(self::sort($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function sort(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data, SORT_STRING);
        }

        return array_map(fn ($v) => is_array($v) ? self::sort($v) : $v, $data);
    }
}

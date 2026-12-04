<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Compares JSON documents by content, ignoring object key order (jsonb reorders keys, so a document
 * read back from PostgreSQL may differ in order from the one that was written).
 */
final class CanonicalJson
{
    public static function encode(mixed $value): string
    {
        return json_encode(self::normalise($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) ?: 'null';
    }

    public static function same(mixed $a, mixed $b): bool
    {
        return self::encode($a) === self::encode($b);
    }

    private static function normalise(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(self::normalise(...), $value);
        }
        ksort($value, SORT_STRING);

        return array_map(self::normalise(...), $value);
    }
}

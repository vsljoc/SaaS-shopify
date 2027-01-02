<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The value for "like ? escape '!'": finds the words anywhere, with % and _ as plain characters.
 *
 * Never use a backslash for this: before PHP 8.4, PDO takes it for an escaped quote, misses the ? after it, and the query fails.
 */
final class Like
{
    public static function has(string $words): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $words).'%';
    }
}

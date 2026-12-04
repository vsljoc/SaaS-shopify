<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Accepts only a same-site relative path such as "/checkout" as a post-sign-in destination.
 * Anything that could leave the site (absolute URLs, "//host", backslashes, control characters)
 * is rejected so the store sign-in can never be used as an open redirect.
 */
final class SafeRedirect
{
    public static function path(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 255) {
            return null;
        }
        if (! str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, '\\')) {
            return null;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }
        $parts = parse_url($value);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user'])) {
            return null;
        }

        return $value;
    }
}

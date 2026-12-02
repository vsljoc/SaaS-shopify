<?php

declare(strict_types=1);

namespace Modules\Tanent\Services;

use Illuminate\Validation\ValidationException;

final class SiteSlug
{
    public const RESERVED = [
        'www', 'admin', 'api', 'app', 'mail', 'support', 'billing', 'static', 'assets',
        'cdn', 'status', 'help', 'root', 'security', 'login', 'register', 'dashboard',
        'auth', 'storage', 'public', 'tenant', 'tenancy', 'localhost', 'super-admin',
    ];

    public static function normalize(string $input): string
    {
        $slug = strtolower(trim($input));

        if (! preg_match('/\A[a-z0-9][a-z0-9-]{1,61}[a-z0-9]\z/', $slug)
            || in_array($slug, self::RESERVED, true) || str_starts_with($slug, 'xn--')) {
            throw ValidationException::withMessages(['domain' => 'Choose an available subdomain using 3–63 letters, numbers or hyphens.']);
        }

        return $slug;
    }
}

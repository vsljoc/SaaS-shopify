<?php

declare(strict_types=1);

namespace App\Site;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Page address rules. A slug is lowercase letters and digits in hyphen-separated groups, up to 80
 * characters; '' is the home page. Reserved words are the fixed storefront paths plus the first
 * segment of every registered route (central routes such as /dashboard match before the page
 * route on every host, so a page there could never be reached).
 */
final class PageSlugs
{
    public const PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';
    public const MAX = 80;

    public const RESERVED = [
        'account', 'cart', 'checkout', 'order', 'products', 'collections', 'work', 'blog',
        'search', 'shop', 'tenancy', 'storage', 'build', 'images', 'up', 'api', 'admin', 'forms',
    ];

    /**
     * First segments of central routes that a page may still use, because nothing answers at the word alone:
     * public booking pages are at /book/{page}, so a site can have its own /book page.
     */
    private const FREE = ['book'];

    private static ?array $routeSegments = null;

    public static function isValid(string $slug): bool
    {
        return strlen($slug) <= self::MAX && preg_match('/^'.self::PATTERN.'$/', $slug) === 1;
    }

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true) || in_array($slug, self::routeSegments(), true);
    }

    /** A valid slug made from a title ("Our story!" → "our-story"), or "page" when nothing is left. */
    public static function fromTitle(string $title): string
    {
        $slug = Str::slug(Str::ascii($title));
        $slug = trim(substr($slug, 0, self::MAX), '-');
        $slug = (string) preg_replace('/-+/', '-', $slug);

        return self::isValid($slug) ? $slug : 'page';
    }

    /** "about" → "about-2" (kept within the length limit). */
    public static function withSuffix(string $slug, int $n): string
    {
        $suffix = '-'.$n;

        return rtrim(substr($slug, 0, self::MAX - strlen($suffix)), '-').$suffix;
    }

    /** @return list<string> */
    private static function routeSegments(): array
    {
        if (self::$routeSegments === null) {
            $segments = [];
            foreach (Route::getRoutes()->getRoutes() as $route) {
                $first = explode('/', trim($route->uri(), '/'))[0] ?? '';
                if ($first !== '' && ! str_contains($first, '{')) {
                    $segments[strtolower($first)] = true;
                }
            }
            self::$routeSegments = array_values(array_diff(array_keys($segments), self::FREE));
        }

        return self::$routeSegments;
    }
}

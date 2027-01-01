<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The time zone people read times in: that of the site a page is about, else the platform's. The database and the
 * code keep UTC; only what is shown is turned, with ->local() on any date (registered in AppServiceProvider).
 */
final class Clock
{
    /** @var array<string, string> site id => zone */
    private array $zones = [];

    public function zone(): string
    {
        try {
            if (tenancy()->initialized) {
                return self::of(tenancy()->tenant);
            }
            $id = request()->route('tenantId');
            if (is_string($id) && $id !== '') {
                return $this->zones[$id] ??= self::of(Tenant::query()->find($id));
            }
        } catch (Throwable) {
            // No site, or one that cannot be read: the platform's zone.
        }

        return self::standard();
    }

    /** After a site's zone was changed in this request. */
    public function forget(): void
    {
        $this->zones = [];
    }

    public static function of(?Tenant $site): string
    {
        $zone = $site?->getAttribute('timezone');

        return is_string($zone) && self::known($zone) ? $zone : self::standard();
    }

    public static function standard(): string
    {
        return (string) config('platform.timezone', 'Asia/Kolkata');
    }

    public static function known(string $zone): bool
    {
        return in_array($zone, DateTimeZone::listIdentifiers(), true);
    }

    /** Today's date where the site is. */
    public function today(): string
    {
        return Carbon::now($this->zone())->toDateString();
    }
}

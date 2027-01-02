<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Services\Calendar\Video\JoinRules;
use App\Services\SiteConnections;
use Illuminate\Http\Request;

/**
 * Booking pages on the customer's own domain (App\Services\WorkspaceDomains). Such an address opens that one booking
 * page, its bookings and its meetings, and nothing else of the tool: no sign-in, no dashboard, no other page.
 */
final class OwnAddress
{
    /** The booking page that answers at this host; null for the platform's own host and for sites. */
    public static function pageAt(string $host): ?BookingPage
    {
        $host = mb_strtolower($host);
        if (self::isPlatform($host) || str_ends_with($host, '.'.config('tenancy.platform_domain'))) {
            return null;
        }

        return BookingPage::query()->whereIn('id', (new BookingPage)->getConnection()->table('site_domains')
            ->where('domain', $host)->whereNotNull('verified_at')->whereNotNull('booking_page_id')->select('booking_page_id'))->first();
    }

    /** May this request be answered here, although it did not come to the platform's own host? */
    public static function serves(Request $request): bool
    {
        $route = $request->route();
        if (! $route?->named('book.*', 'booking.*', 'meet.*') || ($page = self::pageAt($request->getHost())) === null) {
            return false;
        }
        if ($route->named('book.*')) {
            return $route->parameter('page') === $page->slug;
        }
        $key = (string) $route->parameter('key');
        $booking = $route->named('meet.*') ? (JoinRules::find($key)['booking'] ?? null) : BookingAttendee::query()->where('manage_key', $key)->first()?->booking;

        return $booking !== null && (int) $booking->booking_page_id === (int) $page->getKey();
    }

    /** A public link of a booking page: on its own domain when it has one that works. */
    public static function link(?BookingPage $page, string $route, mixed $parameters = []): string
    {
        // Whoever is on one of the page's own addresses stays there.
        if ($page !== null && ! self::isPlatform(request()->getHost()) && self::pageAt(request()->getHost())?->is($page)) {
            return route($route, $parameters);
        }

        return $page?->main_domain ? 'https://'.$page->main_domain.route($route, $parameters, false) : self::platform($route, $parameters);
    }

    /** A link into the tool itself, also while somebody books on a customer's domain. */
    public static function platform(string $route, mixed $parameters = []): string
    {
        return self::isPlatform(request()->getHost()) ? route($route, $parameters) : SiteConnections::platformUrl(route($route, $parameters, false));
    }

    public static function isPlatform(string $host): bool
    {
        return in_array($host, config('tenancy.central_domains'), true);
    }
}

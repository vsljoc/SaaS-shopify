<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Booking numbers and page views. A page view counts once per visitor per day, without cookies:
 * the visitor is a keyed hash of address, browser and day, so it cannot be traced back or across days.
 */
final class Insights
{
    public const PERIODS = ['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'all' => 'All time'];

    public const GROUPS = ['type' => 'Meeting type', 'host' => 'Host', 'page' => 'Booking page'];

    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|curl|wget|python|httpclient|headless|lighthouse|monitor/i';

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function recordView(Request $r, BookingPage $page, ?EventType $type = null): void
    {
        $agent = (string) $r->userAgent();
        if ($agent === '' || preg_match(self::BOTS, $agent) || $r->isMethod('HEAD')) {
            return;
        }
        $day = now()->toDateString();
        try {
            $this->db()->table('cal_page_views')->insertOrIgnore([
                'workspace_id' => $page->workspace_id, 'booking_page_id' => $page->id, 'event_type_id' => $type?->id,
                'target' => $type ? 't:'.$type->id.':p:'.$page->id : 'p:'.$page->id, 'day' => $day,
                'visitor' => substr(hash_hmac('sha256', $r->ip().'|'.$agent.'|'.$day, (string) config('app.key')), 0, 40),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Counting must never break a public booking page.
            report($e);
        }
    }

    public static function since(string $period): ?Carbon
    {
        return match ($period) {
            'today' => now()->startOfDay(),
            '7', '30', '90' => now()->subDays((int) $period)->startOfDay(),
            default => null,
        };
    }

    /**
     * Bookings made in the period (by the time they were made), by their current status, grouped.
     * Members who do not manage the calendar only see their own meetings and no page views.
     */
    public function report(string $workspace, string $period, string $group, ?int $onlyHost = null): array
    {
        $since = self::since($period);
        $bookings = Booking::query()->where('workspace_id', $workspace)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when($onlyHost, fn ($q) => $q->where('host_id', $onlyHost))
            // A time held for payment is not a booking until it is paid.
            ->whereNotIn('status', [Booking::AWAITING_PAYMENT, Booking::EXPIRED]);
        $column = ['type' => 'event_type_id', 'host' => 'host_id', 'page' => 'booking_page_id'][$group];
        // A confirmed meeting whose time is over is not upcoming; it waits for someone to say how it went.
        $over = 'CASE WHEN ends_at < ? THEN 1 ELSE 0 END';
        $counts = (clone $bookings)->toBase()->selectRaw($column.' as k, status, '.$over.' as ended, COUNT(*) as n', [now()->format('Y-m-d H:i:s')])
            ->groupBy($column, 'status', 'ended')->get();

        $views = [];
        $totalViews = null;
        if (! $onlyHost) {
            $q = $this->db()->table('cal_page_views')->where('workspace_id', $workspace)->when($since, fn ($q) => $q->where('day', '>=', $since->toDateString()));
            // A visitor who opens a page and then one of its meeting types is one visit to that page.
            $views = match ($group) {
                'page' => (clone $q)->selectRaw('booking_page_id as k, COUNT(DISTINCT visitor) as n, day')->groupBy('booking_page_id', 'day')->get()->groupBy('k')->map(fn ($d) => (int) $d->sum('n'))->all(),
                'type' => (clone $q)->whereNotNull('event_type_id')->selectRaw('event_type_id as k, COUNT(*) as n')->groupBy('event_type_id')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all(),
                default => [], // Visits are not tied to a host.
            };
            $totalViews = (int) (clone $q)->selectRaw('booking_page_id, day, COUNT(DISTINCT visitor) as n')->groupBy('booking_page_id', 'day')->get()->sum('n');
        }

        $labels = $this->labels($workspace, $group);
        $rows = [];
        foreach ($counts as $c) {
            $key = $c->k === null ? 'none' : (string) $c->k;
            $rows[$key] ??= $this->blank($key, $group, $labels);
            $rows[$key]['booked'] += (int) $c->n;
            $rows[$key][$this->bucket($c->status, (bool) $c->ended)] += (int) $c->n;
        }
        foreach ($views as $k => $n) {
            $key = (string) $k;
            $rows[$key] ??= $this->blank($key, $group, $labels);
            $rows[$key]['views'] = $n;
        }
        foreach ($rows as &$row) {
            $row['rate'] = $row['views'] ? round(100 * $row['booked'] / $row['views'], 1) : null;
        }
        unset($row);
        uasort($rows, fn ($a, $b) => [$b['booked'], $b['views'] ?? 0] <=> [$a['booked'], $a['views'] ?? 0]);

        $totals = ['booked' => 0, 'upcoming' => 0, 'unmarked' => 0, 'cancelled' => 0, 'completed' => 0, 'no_show' => 0];
        foreach ($rows as $row) {
            foreach ($totals as $k => $_) {
                $totals[$k] += $row[$k];
            }
        }
        $totals['views'] = $totalViews;
        $totals['rate'] = $totalViews ? round(100 * $totals['booked'] / $totalViews, 1) : null;
        $ended = $totals['completed'] + $totals['no_show'];
        $totals['no_show_rate'] = $ended ? round(100 * $totals['no_show'] / $ended, 1) : null;

        $totals['revenue'] = app(Payments\PaidBookings::class)->revenue($workspace, $since, $onlyHost);

        return ['rows' => array_values($rows), 'totals' => $totals, 'views_shown' => $totalViews !== null, 'row_views' => $totalViews !== null && $group !== 'host'];
    }

    private function bucket(string $status, bool $over): string
    {
        return match ($status) {
            Booking::CANCELLED => 'cancelled',
            Booking::COMPLETED => 'completed',
            Booking::NO_SHOW => 'no_show',
            default => $over ? 'unmarked' : 'upcoming',
        };
    }

    private function blank(string $key, string $group, array $labels): array
    {
        $none = ['type' => 'Removed meeting type', 'host' => 'No host', 'page' => 'Direct link or API'][$group];

        return ['key' => $key, 'label' => $labels[$key] ?? ($key === 'none' ? $none : 'Removed'), 'booked' => 0, 'upcoming' => 0, 'unmarked' => 0, 'cancelled' => 0, 'completed' => 0, 'no_show' => 0, 'views' => null];
    }

    private function labels(string $workspace, string $group): array
    {
        $map = match ($group) {
            'type' => $this->db()->table('cal_event_types')->where('workspace_id', $workspace)->pluck('title', 'id'),
            'page' => $this->db()->table('cal_booking_pages')->where('workspace_id', $workspace)->pluck('title', 'id'),
            'host' => $this->db()->table('users')->whereIn('id', $this->db()->table('cal_bookings')->where('workspace_id', $workspace)->select('host_id'))->pluck('name', 'id'),
        };

        return $map->mapWithKeys(fn ($v, $k) => [(string) $k => (string) $v])->all();
    }
}

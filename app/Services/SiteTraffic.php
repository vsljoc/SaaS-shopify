<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Support\Clock;
use App\Support\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * What happens around a page of a site: an old address leads to its new one, and a visit is counted. Only sums by day
 * are stored. To tell one visitor from the next, a scrambled form of the address and browser is remembered in the cache
 * until the day ends; its key changes daily, so nobody can be followed from one day to another. No cookie is set.
 */
final class SiteTraffic
{
    public const KEEP_DAYS = 400;

    private const MOST_SOURCES = 200;

    private const BOTS = '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|java\/|headless|lighthouse|facebookexternalhit|uptime|scan|http-client|okhttp|go-http/i';

    /** Runs inside the site, with the answer it gave. */
    public function after(Tenant $site, Request $request, Response $response): Response
    {
        if (! $request->isMethodSafe()) {
            return $response;
        }
        if ($response->getStatusCode() === 404) {
            return rescue(fn (): ?Response => $this->moved($request), null, false) ?? $response;
        }
        if ($this->counts($request, $response)) {
            $seen = $this->seen($site, $request);
            defer(fn () => rescue(fn () => $this->count($site, $seen), null, false));
        }

        return $response;
    }

    public static function path(string $path): string
    {
        return '/'.mb_strtolower(trim(rawurldecode((string) (parse_url('/'.ltrim($path, '/'), PHP_URL_PATH) ?: '/')), '/ '));
    }

    private function moved(Request $request): ?Response
    {
        if (! Schema::connection('tenant')->hasTable('site_redirects')) {
            return null;
        }
        $table = DB::connection('tenant')->table('site_redirects');
        $row = $table->where('from_path', mb_substr(self::path($request->path()), 0, 300))->first();
        if ($row === null) {
            return null;
        }
        $table->where('id', $row->id)->increment('used');
        $to = $row->to_url;
        if ($request->getQueryString() !== null && ! str_contains($to, '?') && ! str_contains($to, '#')) {
            $to .= '?'.$request->getQueryString();
        }

        return new RedirectResponse(str_starts_with($to, '/') ? $request->getSchemeAndHttpHost().$to : $to, 301);
    }

    private function counts(Request $request, Response $response): bool
    {
        $browser = (string) $request->userAgent();

        return $request->isMethod('GET') && $response->getStatusCode() === 200 && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')
            && ! $request->ajax() && ! str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')
            && $browser !== '' && preg_match(self::BOTS, $browser) !== 1
            // People who ask not to be counted are not.
            && $request->header('DNT') !== '1' && $request->header('Sec-GPC') !== '1'
            // Addresses of accounts and orders name a person.
            && preg_match('~^(account|order|_)~', $request->path()) !== 1;
    }

    /** @return array{page: string, source: string, device: string, who: string} */
    private function seen(Tenant $site, Request $request): array
    {
        $from = strtolower((string) parse_url((string) $request->header('Referer'), PHP_URL_HOST));
        $named = $request->query('utm_source');
        $browser = (string) $request->userAgent();

        return ['page' => mb_substr(self::path($request->path()), 0, 190),
            'source' => is_string($named) && preg_match('/^[\w.-]{1,40}$/', $named) ? strtolower($named) : ($from === $request->getHost() ? '' : mb_substr((string) preg_replace('/^www\./', '', $from), 0, 100)),
            'device' => preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $browser) ? 'Tablet' : (preg_match('/Mobi|iPhone/i', $browser) ? 'Phone' : 'Computer'),
            'who' => $request->ip().'|'.$browser];
    }

    private function count(Tenant $site, array $seen): void
    {
        $day = Carbon::now(Clock::of($site))->toDateString();
        $salt = Cache::remember('visits.salt.'.$day, now()->addDays(2), static fn (): string => Str::random(40));
        $new = Cache::add('visits.'.hash('sha256', $salt.'|'.$site->getKey().'|'.$seen['who']), 1, now()->addDay());
        TenantScope::run($site, function () use ($day, $seen, $new): void {
            $table = DB::connection('tenant')->table('site_visits');
            $rows = [['all', '', 1, (int) $new], ['page', $seen['page'], 1, (int) $new]];
            if ($new || $seen['source'] !== '') {
                $source = $seen['source'];
                if ($source !== '' && ! (clone $table)->where(['day' => $day, 'kind' => 'source', 'name' => $source])->exists() && (clone $table)->where(['day' => $day, 'kind' => 'source'])->count() >= self::MOST_SOURCES) {
                    $source = 'other';
                }
                $rows[] = ['source', $source, 1, (int) $new];
            }
            if ($new) {
                $rows[] = ['device', $seen['device'], 1, 1];
            }
            (clone $table)->upsert(array_map(static fn (array $r): array => ['day' => $day, 'kind' => $r[0], 'name' => $r[1], 'views' => $r[2], 'visitors' => $r[3]], $rows), ['day', 'kind', 'name'],
                ['views' => DB::raw('site_visits.views + excluded.views'), 'visitors' => DB::raw('site_visits.visitors + excluded.visitors')]);
            if (random_int(1, 500) === 1) {
                (clone $table)->where('day', '<', Carbon::parse($day)->subDays(self::KEEP_DAYS)->toDateString())->delete();
            }
        });
    }

    /** @return array{days: list<array{day: Carbon, views: int, visitors: int}>, before: object, pages: array, sources: array, devices: array} */
    public function report(Tenant $site, int $days): array
    {
        $today = Carbon::parse(Carbon::now(Clock::of($site))->toDateString());
        $from = $today->copy()->subDays($days - 1);

        return TenantScope::run($site, static function () use ($today, $from, $days): array {
            $table = DB::connection('tenant')->table('site_visits');
            $top = static fn (string $kind, string $by): array => (clone $table)->where('kind', $kind)->where('day', '>=', $from->toDateString())->groupBy('name')->selectRaw('name, sum(views) as views, sum(visitors) as visitors')->orderByDesc($by)->limit(12)->get()->all();
            $known = (clone $table)->where('kind', 'all')->where('day', '>=', $from->toDateString())->get()->keyBy(static fn ($r): string => substr((string) $r->day, 0, 10));
            $list = [];
            for ($d = $from->copy(); $d <= $today; $d->addDay()) {
                $row = $known[$d->toDateString()] ?? null;
                $list[] = ['day' => $d->copy(), 'views' => (int) ($row->views ?? 0), 'visitors' => (int) ($row->visitors ?? 0)];
            }

            return ['days' => $list, 'pages' => $top('page', 'views'), 'sources' => $top('source', 'visitors'), 'devices' => $top('device', 'visitors'),
                'before' => (clone $table)->where('kind', 'all')->where('day', '<', $from->toDateString())->where('day', '>=', $from->copy()->subDays($days)->toDateString())->selectRaw('coalesce(sum(views), 0) as views, coalesce(sum(visitors), 0) as visitors')->first()];
        });
    }
}

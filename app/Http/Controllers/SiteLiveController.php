<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SiteDomains;
use App\Services\SitePublishing;
use App\Services\SiteTraffic;
use App\Support\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Where a site is found, when its changes go out, and who came. */
final class SiteLiveController extends Controller
{
    public const MOST_REDIRECTS = 500;

    public function __construct(private readonly SiteDomains $domains) {}

    public function show(Request $request, string $tenantId): View
    {
        $site = $this->site($tenantId);

        return view('sites.live', ['site' => $site, 'domains' => $domains = $this->domains->of($site), 'servers' => $domains->isEmpty() ? [] : $this->domains->servers(),
            'redirects' => TenantScope::run($site, static fn () => DB::connection('tenant')->table('site_redirects')->orderByDesc('id')->paginate(10))]);
    }

    public function visits(Request $request, string $tenantId, SiteTraffic $traffic): View
    {
        $site = $this->site($tenantId);
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 30;

        return view('sites.visits', ['site' => $site, 'period' => $days] + $traffic->report($site, $days));
    }

    public function plan(Request $request, string $tenantId, SitePublishing $publishing): RedirectResponse
    {
        $site = $this->site($tenantId);
        $data = $request->validate(['publish_at' => ['required', 'date_format:Y-m-d\TH:i']], ['publish_at.*' => 'Choose a day and a time.']);
        $at = $publishing->plan($request->user(), $site, $data['publish_at']);

        return back()->with('status', 'Your saved changes go out on '.$at->local()->format('j M Y, H:i').'.');
    }

    public function unplan(Request $request, string $tenantId, SitePublishing $publishing): RedirectResponse
    {
        $publishing->plan($request->user(), $this->site($tenantId), null);

        return back()->with('status', 'Nothing is published by itself any more.');
    }

    public function addRedirect(Request $request, string $tenantId): RedirectResponse
    {
        $site = $this->site($tenantId);
        $data = $request->validate(['from' => ['required', 'string', 'max:300'], 'to' => ['required', 'string', 'max:500', 'regex:~^(/(?!/)|https://)[^\s\x00-\x1F]*$~']], ['from.*' => 'Type the old address, such as /old-page.', 'to.*' => 'Type a page of your site, such as /about, or an address starting with https://.']);
        $from = SiteTraffic::path((string) preg_replace('~^https?://[^/]+~i', '', $data['from']));
        $path = static fn (string $to): string => str_starts_with($to, '/') ? SiteTraffic::path($to) : $to;
        TenantScope::run($site, static function () use ($from, $data, $path): void {
            $table = DB::connection('tenant')->table('site_redirects');
            if ($from === '/' || $from === $path($data['to'])) {
                throw ValidationException::withMessages(['from' => $from === '/' ? 'The home page can’t lead away.' : 'Both addresses are the same.']);
            }
            $next = (clone $table)->pluck('to_url', 'from_path')->all();
            if (count($next) >= self::MOST_REDIRECTS && ! isset($next[$from])) {
                throw ValidationException::withMessages(['from' => 'You have '.self::MOST_REDIRECTS.' moved pages, the most there can be. Remove some first.']);
            }
            // Follow it: a circle would leave visitors nowhere.
            for ($at = $path($data['to']), $i = 0; isset($next[$at]) && $i <= count($next); $i++) {
                $at = $path($next[$at]);
                if ($at === $from) {
                    throw ValidationException::withMessages(['to' => 'That address leads back to '.$from.'. Choose another one.']);
                }
            }
            $table->updateOrInsert(['from_path' => $from], ['to_url' => $data['to'], 'created_at' => now(), 'updated_at' => now()]);
        });

        return back()->with('status', $from.' now leads to '.$data['to'].'.');
    }

    public function removeRedirect(Request $request, string $tenantId, int $redirect): RedirectResponse
    {
        TenantScope::run($this->site($tenantId), static fn () => DB::connection('tenant')->table('site_redirects')->where('id', $redirect)->delete());

        return back()->with('status', 'Removed.');
    }

    public function addDomain(Request $request, string $tenantId): RedirectResponse
    {
        $name = $this->domains->add($request->user(), $this->site($tenantId), (string) ($request->validate(['domain' => ['required', 'string', 'max:260']])['domain']));

        $ready = $this->domains->of($this->site($tenantId))->firstWhere('domain', $name)?->verified_at !== null;

        return back()->with('status', $name.($ready ? ' is added. It is under a domain you proved already, so it needs no new proof.' : ' is added. Add the two records below where you bought it.'));
    }

    public function checkDomain(Request $request, string $tenantId, int $domain): RedirectResponse
    {
        return back()->with('status', $this->domains->check($this->site($tenantId), $domain));
    }

    public function mainDomain(Request $request, string $tenantId): RedirectResponse
    {
        $id = $request->validate(['domain_id' => ['nullable', 'integer']])['domain_id'] ?? null;

        return back()->with('status', 'Your site is now at '.$this->domains->main($request->user(), $this->site($tenantId), $id === null ? null : (int) $id).'.');
    }

    public function removeDomain(Request $request, string $tenantId, int $domain): RedirectResponse
    {
        return back()->with('status', $this->domains->remove($request->user(), $this->site($tenantId), $domain).' is removed.');
    }

    private function site(string $id): Tenant
    {
        $site = Tenant::query()->findOrFail($id);
        Gate::authorize('manage', $site);

        return $site;
    }
}

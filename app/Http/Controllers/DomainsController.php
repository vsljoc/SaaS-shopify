<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingPage;
use App\Models\Tenant;
use App\Services\Billing\PlanLimits;
use App\Services\Calendar\CalendarAccess;
use App\Services\SiteConnections;
use App\Services\SiteDomains;
use App\Services\ToolSwitches;
use App\Services\WorkspaceDomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Domains: connected once, then used for any site, store or booking page of the account. */
final class DomainsController extends Controller
{
    public function __construct(private readonly WorkspaceDomains $domains, private readonly SiteDomains $addresses, private readonly CalendarAccess $access,
        private readonly SiteConnections $connections, private readonly PlanLimits $limits, private readonly ToolSwitches $tools) {}

    public function index(Request $r): View
    {
        $workspace = $this->managed($r);
        $domains = $this->domains->of($workspace->id)->each(fn (object $d) => $d->records = $this->domains->records($d));

        return view('domains.index', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user())->filter(fn (object $w): bool => $this->access->canManage($r->user(), $w))->values(),
            'domains' => $domains, 'sites' => $this->sites($r, $workspace), 'pages' => $this->pages($r, $workspace),
            'missing' => $this->limits->missing($r->user(), $workspace->id, SiteDomains::KEY),
            // Addresses that were proved one by one for a site, before a whole domain could be.
            'single' => DB::connection(config('tenancy.database.central_connection'))->table('site_domains as d')->join('tenants as t', 't.id', '=', 'd.tenant_id')->whereNull('d.workspace_domain_id')
                ->whereIn('t.workspace_id', $this->limits->group($workspace->id))->orderBy('d.domain')->get(['d.domain', 'd.secure_at', 't.id as site', 't.store_name']),
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $workspace = $this->managed($r);
        $name = $this->domains->connect($workspace->id, (string) $r->validate(['domain' => ['required', 'string', 'max:260']], ['domain.*' => 'Type the domain you bought, such as your-business.com.'])['domain']);

        return $this->to($workspace, $name.' is added. Now add the records below where you bought it.');
    }

    public function check(Request $r, int $domain): RedirectResponse
    {
        $workspace = $this->managed($r);

        return $this->to($workspace, $this->domains->check($this->domains->row($workspace->id, $domain)), $domain);
    }

    public function destroy(Request $r, int $domain): RedirectResponse
    {
        $workspace = $this->managed($r);
        $row = $this->domains->row($workspace->id, $domain);
        $this->domains->disconnect($row);

        return $this->to($workspace, $row->domain.' is removed. Your sites and booking pages are at their first addresses again.');
    }

    public function open(Request $r, int $domain): RedirectResponse
    {
        $workspace = $this->managed($r);
        $row = $this->domains->row($workspace->id, $domain);
        $data = $r->validate(['address' => ['nullable', 'string', 'max:240'], 'opens' => ['required', 'string', 'max:60']], ['opens.*' => 'Choose what this address opens.', 'address.*' => 'Type only what stands before the domain, such as shop.']);

        return $this->to($workspace, $this->domains->open($row, (string) ($data['address'] ?? ''), $this->chosen($r, $workspace, $data['opens'])), $domain);
    }

    public function main(Request $r, int $address): RedirectResponse
    {
        $workspace = $this->managed($r);
        $row = $this->domains->address($workspace->id, $address);
        $this->addresses->makeMain($row);

        return $this->to($workspace, $row->domain.' is the main address now. Links and emails use it.', (int) $row->workspace_domain_id);
    }

    public function close(Request $r, int $address): RedirectResponse
    {
        $workspace = $this->managed($r);
        $row = $this->domains->address($workspace->id, $address);
        $this->addresses->drop($row);

        return $this->to($workspace, $row->domain.' is removed.', (int) $row->workspace_domain_id);
    }

    private function managed(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only the owner and admins can change domains.');

        return $workspace;
    }

    /** What a person chose: "site:…" or "page:…", only from their own lists. */
    private function chosen(Request $r, object $workspace, string $opens): Tenant|BookingPage
    {
        [$kind, $id] = explode(':', $opens, 2) + [1 => ''];
        $found = match ($kind) {
            'site' => $this->sites($r, $workspace)->first(fn (Tenant $s): bool => (string) $s->getKey() === $id),
            'page' => $this->pages($r, $workspace)->first(fn (BookingPage $p): bool => (string) $p->getKey() === $id),
            default => null,
        };

        return $found ?? throw ValidationException::withMessages(['opens' => 'Choose what this address opens.']);
    }

    private function sites(Request $r, object $workspace): Collection
    {
        $mine = $this->limits->group($workspace->id);

        return $this->connections->sites($r->user())->filter(static fn (Tenant $s): bool => in_array((string) $s->workspace_id, $mine, true))->values();
    }

    private function pages(Request $r, object $workspace): Collection
    {
        $mine = $this->limits->group($workspace->id);

        return ! $this->tools->on('calendar') ? collect() : $this->connections->pages($r->user())->filter(static fn (BookingPage $p): bool => in_array((string) $p->workspace_id, $mine, true))->values();
    }

    private function to(object $workspace, string $said, ?int $domain = null): RedirectResponse
    {
        return redirect()->to(route('domains.index', request()->filled('workspace') ? ['workspace' => $workspace->id] : []).($domain === null ? '' : '#domain-'.$domain))->with('status', $said);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\SiteLifecycle;
use App\Support\Like;
use Illuminate\Database\Connection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Platform console: every customer and every site, and taking one of them offline. */
final class PlatformPeopleController extends Controller
{
    public function __construct(private readonly SiteLifecycle $life) {}

    public function index(Request $request): View
    {
        $q = $this->words($request);
        $people = User::query()->where('role', '<>', 'super_admin')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw("lower(name) like ? escape '!'", [$this->like($q)])->orWhereRaw("lower(email) like ? escape '!'", [$this->like($q)])))
            ->orderByDesc('id')->paginate(10)->withQueryString();

        return view('platform.people.index', ['people' => $people, 'q' => $q, 'facts' => $this->facts($people->getCollection())]);
    }

    public function sites(Request $request): View
    {
        $q = $this->words($request);
        $state = in_array($request->query('state'), ['active', 'suspended', 'closed', 'provisioning_failed'], true) ? $request->query('state') : null;
        $sites = Tenant::query()->whereNotIn('id', \App\Models\SiteTemplate::query()->whereNotNull('workspace_tenant_id')->select('workspace_tenant_id'))
            ->when($state !== null, fn ($w) => $w->where('status', $state))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw("lower(store_name) like ? escape '!'", [$this->like($q)])->orWhereRaw("lower(platform_host) like ? escape '!'", [$this->like($q)])))
            ->orderByDesc('created_at')->paginate(10)->withQueryString();

        return view('platform.people.sites', ['sites' => $sites, 'q' => $q, 'state' => $state, 'owners' => User::query()->findMany($sites->pluck('owner_id'))->keyBy('id'), 'plans' => $this->plans($sites->pluck('workspace_id'))]);
    }

    public function show(int $person): View
    {
        $person = $this->person($person);
        $sites = $this->life->sitesOf($person);

        return view('platform.people.show', ['person' => $person, 'sites' => $sites, 'plans' => $this->plans($sites->pluck('workspace_id')), 'life' => $this->life, 'facts' => $this->facts(collect([$person]))[$person->id],
            'did' => $this->db()->table('audit_log')->where('user_id', $person->id)->orderByDesc('id')->limit(10)->get()]);
    }

    public function suspendSite(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->life->suspend($site, $this->reason($request));

        return back()->with('status', $site->store_name.' is offline. Its owner got an email.');
    }

    public function resumeSite(string $tenantId): RedirectResponse
    {
        $site = Tenant::query()->findOrFail($tenantId);
        $this->life->resume($site);

        return back()->with('status', $site->store_name.' is online again.');
    }

    public function suspend(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($person);
        $reason = $this->reason($request);
        $sites = $this->life->suspendPerson($person, $reason, $request->boolean('sites'));

        return back()->with('status', $person->name.' can’t sign in any more.'.($sites ? ' '.$sites.' '.str('site')->plural($sites).' went offline.' : ''));
    }

    public function resume(int $person): RedirectResponse
    {
        $person = $this->person($person);
        $this->life->resumePerson($person);

        return back()->with('status', $person->name.' can sign in again. Sites that are offline stay offline until you bring them back.');
    }

    private function person(int $id): User
    {
        return User::query()->where('role', '<>', 'super_admin')->findOrFail($id);
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.*' => 'Write why, in up to 300 letters. The owner reads it.'])['reason']);
    }

    private function words(Request $request): string
    {
        $q = $request->query('q');

        return is_string($q) ? mb_substr(trim($q), 0, 100) : '';
    }

    private function like(string $q): string
    {
        return Like::has(mb_strtolower($q));
    }

    /** @return array<int, array{sites: int, wallet: int, seen: ?string}> by person */
    private function facts(Collection $people): array
    {
        $ids = $people->pluck('id');
        $sites = $this->db()->table('tenants')->whereIn('owner_id', $ids)->groupBy('owner_id')->selectRaw('owner_id, count(*) as many')->pluck('many', 'owner_id');
        $wallets = $this->db()->table('wallet_accounts')->whereIn('user_id', $ids)->pluck('balance_minor', 'user_id');
        $seen = $this->db()->table('audit_log')->whereIn('user_id', $ids)->where('action', 'account.sign-in')->groupBy('user_id')->selectRaw('user_id, max(at) as last')->pluck('last', 'user_id');

        return $ids->mapWithKeys(fn ($id): array => [$id => ['sites' => (int) ($sites[$id] ?? 0), 'wallet' => (int) ($wallets[$id] ?? 0), 'seen' => $seen[$id] ?? null]])->all();
    }

    /** @return Collection<string, string> workspace => name of its plan */
    private function plans(Collection $workspaces): Collection
    {
        // A plan from before may still be with what was moved into the account.
        $account = DB::raw('coalesce(w.merged_into, w.id)');

        return $this->db()->table('billing_subscriptions as s')->join('billing_plans as p', 'p.id', '=', 's.plan_id')->join('workspaces as w', 'w.id', '=', 's.workspace_id')->whereIn($account, $workspaces->filter())->whereIn('s.status', ['active', 'past_due', 'trialing'])
            ->where('s.period_ends_at', '>', now())->orderBy('s.period_starts_at')->selectRaw('p.name, coalesce(w.merged_into, w.id) as account')->pluck('name', 'account');
    }

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}

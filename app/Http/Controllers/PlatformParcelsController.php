<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\CourierCatalog;
use App\Platform\ToolCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Shipping\ParcelFinder;
use App\Services\Shipping\OwnCourier;
use App\Services\Shipping\ParcelLog;
use App\Services\Shipping\ShipFees;
use App\Services\ToolSwitches;
use App\Shipping\ParcelStates as S;
use App\Support\Clock;
use App\Support\Like;
use App\Support\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform console → Parcels: what sellers send with their own couriers, and what the platform takes for it. */
final class PlatformParcelsController extends Controller
{
    public const DAYS = [7 => '7 days', 30 => '30 days', 90 => '90 days'];

    public function __construct(private readonly ShipFees $fees, private readonly ToolSwitches $tools) {}

    public function overview(Request $r): View
    {
        $days = isset(self::DAYS[(int) $r->query('days')]) ? (int) $r->query('days') : 30;
        $zone = app(Clock::class)->zone();
        $from = now($zone)->subDays($days - 1)->startOfDay()->utc();
        $made = static fn () => Parcel::query()->where('created_at', '>=', $from);
        $kept = (int) $made()->where('fee_state', Parcel::FEE_PAID)->sum(\Illuminate\Support\Facades\DB::raw('fee_minor - coalesce(cost_minor, 0)'));
        $states = $made()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $of = static fn (string ...$s): int => (int) $states->only($s)->sum();
        $perDay = [];
        // Counted here, so a day is a day where the platform is.
        foreach ($made()->toBase()->orderBy('id')->select(['id', 'created_at'])->lazyById(2000, 'id') as $row) {
            $day = Carbon::parse($row->created_at)->setTimezone($zone)->format('Y-m-d');
            $perDay[$day] = ($perDay[$day] ?? 0) + 1;
        }
        $list = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = now($zone)->subDays($i);
            $list[$day->format('Y-m-d')] = ['label' => $day->format('j M'), 'n' => $perDay[$day->format('Y-m-d')] ?? 0];
        }

        return view('platform.parcels.overview', [
            'days' => $days, 'kept' => $kept, 'perDay' => $list,
            'numbers' => ['all' => (int) $states->sum(), 'moving' => $of(...S::MOVING), 'delivered' => $of(S::DELIVERED), 'back' => $of(S::RETURNING, S::RETURNED), 'failed' => $of(S::FAILED), 'checking' => Parcel::query()->where('state', S::CHECKING)->count()],
            'couriers' => $made()->toBase()->selectRaw("courier, count(*) as n, count(case when state = 'delivered' then 1 end) as delivered, count(case when state in ('returning', 'returned') then 1 end) as back, count(case when state = 'failed' then 1 end) as failed, sum(case when fee_state = 'paid' then fee_minor - coalesce(cost_minor, 0) else 0 end) as fees")->groupBy('courier')->orderByDesc('n')->get(),
            'stores' => Tenant::query()->whereIn('id', $made()->select('tenant_id'))->count(), 'accounts' => CourierAccount::query()->connected()->count(), 'broken' => CourierAccount::query()->connected()->where('status', CourierAccount::PROBLEM)->count(),
        ]);
    }

    public function index(Request $r): View
    {
        $find = ParcelFinder::asked($r);
        $store = trim((string) $r->query('store'));
        $within = fn () => Parcel::query()->when($store !== '', fn ($q) => $q->whereIn('tenant_id', Tenant::query()->whereRaw("lower(store_name) like ? escape '!'", [Like::has(mb_strtolower(mb_substr($store, 0, 80)))])->select('id')))
            ->when(ctype_digit((string) $r->query('person')), fn ($q) => $q->where('payer_id', (int) $r->query('person')));

        return view('platform.parcels.index', ['find' => $find, 'store' => $store, 'person' => ctype_digit((string) $r->query('person')) ? User::query()->find((int) $r->query('person')) : null,
            'counts' => ParcelFinder::groups(ParcelFinder::apply($within(), $find, false)), 'parcels' => ParcelFinder::apply($within()->with('site'), $find)->orderByDesc('id')->paginate(40)->withQueryString()]);
    }

    /** One parcel with its whole log, also the days its seller no longer sees. */
    public function show(string $parcel, ParcelLog $log): View
    {
        $parcel = Parcel::query()->with(['site', 'account'])->where('uid', $parcel)->firstOrFail();

        return view('platform.parcels.show', ['parcel' => $parcel, 'payer' => $parcel->payer_id ? User::query()->find($parcel->payer_id) : null, 'log' => $log->ofOrder($parcel->tenant_id, $parcel->order_id, true)]);
    }

    public function people(Request $r): View
    {
        $q = trim(mb_substr((string) $r->query('q'), 0, 80));
        $show = in_array($r->query('show'), ['own', 'blocked'], true) ? $r->query('show') : null;
        $db = $this->fees->db();
        $users = User::query()->where(fn ($w) => $w->whereIn('id', CourierAccount::query()->join('tenants', 'tenants.id', '=', 'ship_accounts.tenant_id')->select('tenants.owner_id'))->orWhereIn('id', $db->table('ship_terms')->select('user_id'))->orWhereIn('id', Parcel::query()->select('payer_id')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw("lower(name) like ? escape '!'", [Like::has(mb_strtolower($q))])->orWhereRaw("lower(email) like ? escape '!'", [Like::has(mb_strtolower($q))])))
            ->when($show === 'own', fn ($w) => $w->whereIn('id', $db->table('ship_terms')->where(fn ($t) => $t->whereNotNull('prepaid_minor')->orWhereNotNull('cod_minor')->orWhereNotNull('ours_percent')->orWhereNotNull('ours_fixed_minor')->orWhere('credit_minor', '>', 0))->select('user_id')))
            ->when($show === 'blocked', fn ($w) => $w->whereIn('id', $db->table('ship_terms')->where('blocked', true)->select('user_id')))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $ids = $users->pluck('id');

        return view('platform.parcels.people', ['people' => $users, 'q' => $q, 'show' => $show, 'terms' => $ids->mapWithKeys(fn (int $id): array => [$id => $this->fees->of($id)]),
            'sent' => Parcel::query()->toBase()->whereIn('payer_id', $ids)->selectRaw("payer_id, count(*) as n, sum(case when fee_state = 'paid' then fee_minor else 0 end) as fees")->groupBy('payer_id')->get()->keyBy('payer_id'),
            'wallets' => $db->table('wallet_accounts')->whereIn('user_id', $ids)->pluck('balance_minor', 'user_id')]);
    }

    public function person(int $person): View
    {
        $person = User::query()->where('role', '<>', 'super_admin')->findOrFail($person);
        $sites = Tenant::query()->where('owner_id', $person->id)->where('site_type', 'ecommerce')->get();

        return view('platform.parcels.person', ['person' => $person, 'saved' => $this->fees->db()->table('ship_terms')->where('user_id', $person->id)->first(), 'standard' => $this->fees->standard(), 'ours' => app(OwnCourier::class)->standard(), 'terms' => $this->fees->of($person->id),
            'wallet' => (int) $this->fees->db()->table('wallet_accounts')->where('user_id', $person->id)->value('balance_minor'), 'sites' => $sites->keyBy('id'), 'accounts' => CourierAccount::query()->connected()->whereIn('tenant_id', $sites->modelKeys())->get(),
            'recent' => Parcel::query()->where('payer_id', $person->id)->orderByDesc('id')->limit(10)->get()]);
    }

    public function savePerson(Request $r, int $person): RedirectResponse
    {
        $person = User::query()->where('role', '<>', 'super_admin')->findOrFail($person);
        $this->readMoney($r, ['prepaid', 'cod', 'credit', 'ours_fixed']);
        $d = $r->validate(['prepaid' => ['nullable', 'regex:'.Rupees::PATTERN], 'cod' => ['nullable', 'regex:'.Rupees::PATTERN], 'credit' => ['nullable', 'regex:'.Rupees::PATTERN], 'ours_fixed' => ['nullable', 'regex:'.Rupees::PATTERN], 'ours_percent' => ['nullable', 'regex:/^[0-9]{1,3}(\.[0-9]{1,2})?$/', 'numeric', 'max:300'], 'blocked' => ['nullable', 'boolean'], 'note' => ['nullable', 'string', 'max:300']],
            ['prepaid.*' => 'Enter an amount in rupees, or leave it empty.', 'cod.*' => 'Enter an amount in rupees, or leave it empty.', 'credit.*' => 'Enter an amount in rupees, or leave it empty.', 'ours_fixed.*' => 'Enter an amount in rupees, or leave it empty.', 'ours_percent.*' => 'Enter a percentage from 0 to 300, or leave it empty.', 'note.*' => 'Keep the note to 300 characters.']);
        $minor = static fn (?string $v): ?int => $v === null || $v === '' ? null : Rupees::toMinor($v);
        $this->fees->saveFor($person->id, ['prepaid_minor' => $minor($d['prepaid'] ?? null), 'cod_minor' => $minor($d['cod'] ?? null), 'credit_minor' => $minor($d['credit'] ?? null) ?? 0, 'blocked' => $r->boolean('blocked'), 'note' => $d['note'] ?? null,
            'ours_percent' => filled($d['ours_percent'] ?? null) ? PlatformOwnCourierController::hundredths($d['ours_percent']) : null, 'ours_fixed_minor' => $minor($d['ours_fixed'] ?? null)], (int) $r->user()->id);

        return redirect()->route('platform.parcels.person', $person->id)->with('status', 'Saved for '.$person->name.'. It counts from the next parcel.');
    }

    public function fees(PlatformSettingsRepository $settings): View
    {
        return view('platform.parcels.fees', ['standard' => $this->fees->standard(), 'changed' => $settings->lastChange(ShipFees::SETTING), 'own' => $this->fees->db()->table('ship_terms')->where(fn ($t) => $t->whereNotNull('prepaid_minor')->orWhereNotNull('cod_minor'))->count()]);
    }

    public function saveFees(Request $r): RedirectResponse
    {
        $this->readMoney($r, ['prepaid', 'cod']);
        $d = $r->validate(['prepaid' => ['required', 'regex:'.Rupees::PATTERN], 'cod' => ['required', 'regex:'.Rupees::PATTERN]], ['*' => 'Enter an amount in rupees, or 0.']);
        $this->fees->saveStandard(Rupees::toMinor($d['prepaid']), Rupees::toMinor($d['cod']), (int) $r->user()->id);

        return redirect()->route('platform.parcels.fees')->with('status', 'Saved. The new fees count from the next parcel.');
    }

    public function couriers(PlatformSettingsRepository $settings): View
    {
        $used = CourierAccount::query()->connected()->toBase()->selectRaw('courier, count(*) as n')->groupBy('courier')->pluck('n', 'courier');
        $groups = ['ours' => [], 'tried' => [], 'untried' => []];
        foreach (CourierCatalog::all() as $key => $courier) {
            $n = (int) ($used[$key] ?? 0);
            $groups[$key === CourierCatalog::OURS ? 'ours' : ($courier['tried'] ? 'tried' : 'untried')]['parcels.'.$key] = ToolCatalog::find('parcels.'.$key) + ['note' => $n === 0 ? null : $n.' '.($n === 1 ? 'account is' : 'accounts are').($key === CourierCatalog::OURS ? ' using it.' : ' connected.'), 'off' => 'Nothing new can be sent with it once you save'];
        }

        return view('platform.parcels.couriers', ['groups' => array_map(static fn (array $g): array => array_map(static fn (array $t): array => array_filter($t, static fn ($v): bool => $v !== null), $g), $groups), 'tools' => $this->tools, 'changed' => $settings->lastChange(ToolSwitches::SETTING)]);
    }

    public function saveCouriers(Request $r): RedirectResponse
    {
        $known = ['string', Rule::in(array_map(static fn (string $k): string => 'parcels.'.$k, array_keys(CourierCatalog::all())))];
        $given = $r->validate(['shown' => ['required', 'array'], 'shown.*' => $known, 'on' => ['nullable', 'array'], 'on.*' => $known], ['*' => 'The switches could not be read. Open the page again and try once more.']);
        $changes = $this->tools->save($given['shown'], $given['on'] ?? [], (int) $r->user()->id);
        $names = static fn (array $keys): string => implode(', ', array_map(static fn (string $key): string => ToolCatalog::find($key)['label'], $keys));
        $parts = array_filter([$changes['on'] ? 'On: '.$names($changes['on']).'.' : null, $changes['off'] ? 'Off: '.$names($changes['off']).'.' : null]);

        return redirect()->route('platform.parcels.couriers')->with('status', $parts ? 'Saved. '.implode(' ', $parts) : 'Saved. Nothing changed.');
    }

    private function readMoney(Request $r, array $fields): void
    {
        $r->merge(array_map(static fn ($v) => Rupees::normalize($v), $r->only($fields)));
    }
}

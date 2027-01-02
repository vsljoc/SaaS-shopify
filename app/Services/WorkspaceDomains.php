<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Calendar\BookingPage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Domains of an account. A domain is proved once, with one TXT record. After that any address under it (the domain
 * itself, www., shop., book. …) can open a site or a booking page without another proof. App\Services\SiteDomains looks
 * after the single addresses. Who may do this is checked by the caller: the owner and admins of the account.
 */
final class WorkspaceDomains
{
    /** Addresses under one domain. */
    public const MOST = 50;

    /** Seconds a person waits for "Check now". Addresses that are left get their turn from the schedule at once. */
    private const WAIT = 12;

    public function __construct(private readonly SiteDomains $addresses, private readonly DomainProbe $probe, private readonly PlanLimits $limits) {}

    /** The domains of an account with their addresses in ->addresses. */
    public function of(string $workspace): Collection
    {
        $domains = $this->table()->whereIn('workspace_id', $this->limits->group($workspace))->orderBy('id')->get();
        $all = $this->db()->table('site_domains as d')->leftJoin('tenants as t', 't.id', '=', 'd.tenant_id')->leftJoin('cal_booking_pages as p', 'p.id', '=', 'd.booking_page_id')
            ->whereIn('d.workspace_domain_id', $domains->pluck('id'))->orderBy('d.domain')
            ->get(['d.*', 't.store_name', 't.status', 't.main_domain as site_main', 'p.title', 'p.slug as page_slug', 'p.is_active', 'p.main_domain as page_main'])->groupBy('workspace_domain_id');

        return $domains->each(static fn (object $d) => $d->addresses = $all[$d->id] ?? collect());
    }

    public function row(string $workspace, int $id): object
    {
        return $this->table()->whereIn('workspace_id', $this->limits->group($workspace))->where('id', $id)->first() ?? abort(404);
    }

    /** The domain of this account an address belongs to. */
    public function over(string $workspace, string $address): ?object
    {
        return $this->table()->whereIn('workspace_id', $this->limits->group($workspace))->get()->first(static fn (object $d): bool => self::under($address, $d->domain));
    }

    public static function under(string $address, string $domain): bool
    {
        return $address === $domain || str_ends_with($address, '.'.$domain);
    }

    public function connect(string $workspace, string $typed): string
    {
        // Proving www.brand.com would leave out brand.com and shop.brand.com.
        $domain = (string) preg_replace('/^www\.(?=.+\.)/', '', $this->addresses->name($typed));
        if (($over = $this->over($workspace, $domain)) !== null) {
            throw ValidationException::withMessages(['domain' => $over->domain === $domain ? 'You connected '.$domain.' already.' : $over->domain.' is connected already. Add '.$domain.' as an address there.']);
        }
        $this->needFree($domain);
        // Addresses proved one by one before belong to the domain from now on, and are counted with it.
        $old = fn (): Builder => $this->db()->table('site_domains')->whereNull('workspace_domain_id')->where(static fn (Builder $q) => $q->where('domain', $domain)->orWhere('domain', 'like', '%.'.$domain))
            ->whereIn('tenant_id', $this->db()->table('tenants')->whereIn('workspace_id', $this->limits->group($workspace))->select('id'));
        $this->limits->adding($workspace, SiteDomains::KEY, 'domain', function () use ($workspace, $domain, $old): void {
            $id = $this->table()->insertGetId(['workspace_id' => $workspace, 'domain' => $domain, 'token' => 'site-'.Str::lower(Str::random(32)), 'created_at' => now(), 'updated_at' => now()]);
            $old()->update(['workspace_domain_id' => $id]);
        }, $old()->exists() ? 0 : 1);

        return $domain;
    }

    /** Looks for the proof, and then at every address. @return string what was found, for the owner */
    public function check(object $domain): string
    {
        $now = now();
        if (! $domain->verified_at) {
            $this->table()->where('id', $domain->id)->update(['checked_at' => $now, 'updated_at' => $now, 'next_check_at' => SiteDomains::later($domain)]);
            $found = $this->probe->txt(SiteDomains::proof($domain->domain));
            if ($found === null) {
                return 'The name servers of '.$domain->domain.' did not answer just now. We look again by ourselves.';
            }
            if (! in_array($domain->token, $found, true)) {
                return 'The TXT record is not there yet. After you add it, it can take up to an hour until it shows. We look again by ourselves.';
            }
            try {
                $this->table()->where('id', $domain->id)->update(['verified_at' => $now]);
            } catch (UniqueConstraintViolationException) {
                return $domain->domain.' is connected to another account here already. Write to us if it is yours.';
            }
        } else {
            $this->table()->where('id', $domain->id)->update(['checked_at' => $now]);
        }
        // Those that do not work yet first: they are what somebody waits for.
        $rows = $this->addressesOf($domain)->orderByRaw('case when secure_at is null then 0 else 1 end')->orderBy('checked_at')->orderBy('id')->get();
        $until = microtime(true) + self::WAIT;
        $said = collect();
        foreach ($rows as $row) {
            if (microtime(true) >= $until) {
                $this->addressesOf($domain)->whereIn('id', $rows->slice($said->count())->pluck('id'))->update(['next_check_at' => $now]);
                break;
            }
            $said->push(rescue(fn (): string => $this->addresses->look($row), $row->domain.' could not be checked just now. We try again soon.'));
        }
        $works = $this->addressesOf($domain)->whereNotNull('secure_at')->count();

        return match (true) {
            $rows->isEmpty() => $domain->domain.' is yours. Now choose what it opens.',
            $works === $rows->count() => $works === 1 ? $said->first() : 'All '.$works.' addresses work.',
            $rows->count() === 1 => $said->first(),
            default => $domain->domain.' is yours. '.$works.' of '.$rows->count().' addresses work.',
        };
    }

    /** Lets an address of the domain open a site or a booking page. $before: what stands in front of the domain, or nothing. */
    public function open(object $domain, string $before, Tenant|BookingPage $what): string
    {
        $before = rtrim(mb_strtolower(trim($before)), '.');
        $typed = $before === '' || $before === '@' ? $domain->domain : (self::under($before, $domain->domain) ? $before : $before.'.'.$domain->domain);
        $address = $this->addresses->name($typed, 'address');
        if (! self::under($address, $domain->domain)) {
            throw ValidationException::withMessages(['address' => 'Type only what stands before '.$domain->domain.'.']);
        }
        if ($this->addressesOf($domain)->count() >= self::MOST) {
            throw ValidationException::withMessages(['address' => 'A domain can have '.self::MOST.' addresses. Remove one first.']);
        }
        if ($this->addressesOf($domain)->where('domain', $address)->exists()) {
            throw ValidationException::withMessages(['address' => $address.' opens something already. Remove it below first, then add it again.']);
        }
        if ($this->addresses->taken($address)) {
            throw ValidationException::withMessages(['address' => $address.' already belongs to a site or booking page here.']);
        }
        $id = $this->db()->table('site_domains')->insertGetId([$what instanceof Tenant ? 'tenant_id' : 'booking_page_id' => $what->getKey(), 'workspace_domain_id' => $domain->id,
            'domain' => $address, 'token' => 'site-'.Str::lower(Str::random(32)), 'created_at' => now(), 'updated_at' => now()]);
        $name = $what instanceof Tenant ? $what->store_name : $what->title;
        $start = $address.' will open '.$name.'. ';
        if (! $domain->verified_at) {
            return $start.'Add the records, then press Check now.';
        }
        $row = $this->db()->table('site_domains')->where('id', $id)->first();

        return $start.$this->addresses->look($row);
    }

    public function address(string $workspace, int $id): object
    {
        return $this->db()->table('site_domains')->where('id', $id)->whereIn('workspace_domain_id', $this->table()->whereIn('workspace_id', $this->limits->group($workspace))->select('id'))->first() ?? abort(404);
    }

    /** Takes a domain away with its addresses. What they opened stays at its first address. */
    public function disconnect(object $domain): void
    {
        $this->db()->transaction(function () use ($domain): void {
            foreach ($this->addressesOf($domain)->get() as $row) {
                $this->addresses->drop($row);
            }
            $this->table()->where('id', $domain->id)->delete();
        });
    }

    /** Looks again at domains that wait for their proof. Their addresses have SiteDomains::checkAll(). */
    public function checkWaiting(float $until): int
    {
        $due = $this->table()->whereNull('verified_at')->where('created_at', '>', now()->subDays(60))->where(fn (Builder $q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))
            ->orderByRaw('case when next_check_at is null then 0 else 1 end')->orderBy('next_check_at')->orderBy('id')->limit(1000)->pluck('id');

        return SiteDomains::turns($due, $until, $this->table(...), fn (object $d) => $this->check($d));
    }

    /**
     * What to enter where the domain was bought. With the record for * every later address works without another visit there.
     *
     * @return list<array{type: string, name: string, value: string, why: string, done: bool}>
     */
    public function records(object $domain): array
    {
        $records = [['type' => 'TXT', 'name' => SiteDomains::proof(''), 'value' => $domain->token, 'why' => 'Proves that the domain is yours', 'done' => (bool) $domain->verified_at]];
        foreach ($this->addresses->servers() as $ip) {
            $type = str_contains($ip, ':') ? 'AAAA' : 'A';
            $records[] = ['type' => $type, 'name' => '*', 'value' => $ip, 'why' => 'For www, shop, book and every other address', 'done' => false];
            $records[] = ['type' => $type, 'name' => '@', 'value' => $ip, 'why' => 'For '.$domain->domain.' itself. Leave it out if that opens another website', 'done' => false];
        }

        return $records;
    }

    private function needFree(string $domain): void
    {
        if ($this->table()->where('domain', $domain)->whereNotNull('verified_at')->exists()) {
            throw ValidationException::withMessages(['domain' => $domain.' is connected to another account here. Write to us if it is yours.']);
        }
    }

    private function addressesOf(object $domain): Builder
    {
        return $this->db()->table('site_domains')->where('workspace_domain_id', $domain->id);
    }

    private function table(): Builder
    {
        return $this->db()->table('workspace_domains');
    }

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}

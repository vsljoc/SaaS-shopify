<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Addresses of their own for sites. A name answers only after its owner proved it with a TXT record: many names may
 * lead to this server, and without the proof the first person to type one in would get somebody else's visitors.
 */
final class SiteDomains
{
    public const KEY = 'domains.custom';

    public const MOST = 5;

    public function __construct(private readonly DomainProbe $probe, private readonly PlanLimits $limits) {}

    public function of(Tenant $site): Collection
    {
        return $this->table()->where('tenant_id', $site->id)->orderBy('id')->get();
    }

    /** The name of the record that proves a name. */
    public static function proof(string $domain): string
    {
        return '_site-check.'.$domain;
    }

    /** What the addresses of a name must be. @return list<string> */
    public function servers(): array
    {
        $fixed = array_values(array_filter(array_map('trim', explode(',', (string) config('platform.server_ips')))));

        return $fixed !== [] ? $fixed : $this->probe->addresses((string) config('tenancy.platform_domain'));
    }

    public function add(User $actor, Tenant $site, string $typed): string
    {
        Gate::forUser($actor)->authorize('manage', $site);
        $domain = $this->name($typed);
        if ($this->table()->where('tenant_id', $site->id)->count() >= self::MOST) {
            throw ValidationException::withMessages(['domain' => 'A site can have '.self::MOST.' addresses of its own. Remove one first.']);
        }
        if (DB::connection(config('tenancy.database.central_connection'))->table('domains')->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => 'This address already belongs to a site here.']);
        }
        try {
            $this->limits->adding((string) $site->workspace_id, self::KEY, 'domain', fn () => $this->table()->insert(['tenant_id' => $site->id, 'domain' => $domain, 'token' => 'site-'.Str::lower(Str::random(32)), 'created_at' => now(), 'updated_at' => now()]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['domain' => 'You added this address already.']);
        }

        return $domain;
    }

    /** @return string what was found, for the owner */
    public function check(Tenant $site, int $id): string
    {
        $row = $this->row($site, $id);
        $now = now();
        $set = ['checked_at' => $now, 'updated_at' => $now];
        if (! $row->verified_at) {
            if (! in_array($row->token, $this->probe->txt(self::proof($row->domain)), true)) {
                $this->table()->where('id', $row->id)->update($set);

                return 'The TXT record is not there yet. After you add it, it can take up to an hour until it shows.';
            }
            try {
                DB::connection(config('tenancy.database.central_connection'))->transaction(fn () => $site->domains()->create(['domain' => $row->domain]));
            } catch (UniqueConstraintViolationException) {
                return 'This address already belongs to another site here.';
            }
            $set['verified_at'] = $now;
        }
        // The certificate is asked for only when the name leads here, so this never calls on a stranger's computer.
        $here = array_intersect($this->probe->addresses($row->domain), $this->servers()) !== [];
        $safe = $here && $this->probe->secure($row->domain);
        $this->table()->where('id', $row->id)->update($set + ['points_at' => $here ? ($row->points_at ?? $now) : null, 'secure_at' => $safe ? ($row->secure_at ?? $now) : null]);

        if ($safe && ! $row->secure_at) {
            \App\Services\Push\Alerts::site($site, 'sites', $row->domain.' works', 'Visitors reach '.$site->store_name.' at your own address now.', \App\Services\Push\Alerts::path('sites.index'), 'domain-'.$row->id);
        } elseif ($row->secure_at && ! $safe) {
            \App\Services\Push\Alerts::site($site, 'sites', $row->domain.' does not work any more', 'The address no longer leads to '.$site->store_name.'. Look at its DNS settings.', \App\Services\Push\Alerts::path('sites.index'), 'domain-'.$row->id);
        }

        return match (true) {
            $safe => $row->domain.' works.',
            $here => $row->domain.' leads here. Its security certificate is being made; that can take up to an hour.',
            default => 'The address is yours. Now it still has to lead here: add the A record.',
        };
    }

    /** The address a site is known by; null goes back to the one it began with. */
    public function main(User $actor, Tenant $site, ?int $id): string
    {
        Gate::forUser($actor)->authorize('manage', $site);
        $row = $id === null ? null : $this->row($site, $id);
        if ($row !== null && (! $row->verified_at || ! $row->secure_at)) {
            throw ValidationException::withMessages(['domain' => 'This address does not work yet. Check it first.']);
        }
        $site->update(['main_domain' => $row?->domain]);

        return $row->domain ?? (string) $site->platform_host;
    }

    public function remove(User $actor, Tenant $site, int $id): string
    {
        Gate::forUser($actor)->authorize('manage', $site);
        $row = $this->row($site, $id);
        DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($site, $row): void {
            if ($row->verified_at) {
                $site->domains()->where('domain', $row->domain)->delete();
            }
            $this->table()->where('id', $row->id)->delete();
            if ($site->main_domain === $row->domain) {
                $site->update(['main_domain' => null]);
            }
        });

        return $row->domain;
    }

    /** Names that are proved and lead here: the server makes certificates for these. @return list<string> */
    public function leadingHere(): array
    {
        return $this->table()->join('tenants', 'tenants.id', '=', 'site_domains.tenant_id')->where('tenants.status', 'active')->whereNotNull('verified_at')->whereNotNull('points_at')->orderBy('site_domains.domain')->pluck('site_domains.domain')->all();
    }

    /** Looks again at names that are not ready, and at ready ones once a day. */
    public function checkAll(): int
    {
        $rows = $this->table()->where('created_at', '>', now()->subDays(60))->where(fn (Builder $q) => $q->whereNull('secure_at')->orWhere('checked_at', '<', now()->subDay()))
            ->orWhere(fn (Builder $q) => $q->whereNotNull('verified_at')->where('checked_at', '<', now()->subDay()))->orderBy('checked_at')->limit(100)->get();
        foreach ($rows as $row) {
            $site = Tenant::query()->where('status', 'active')->find($row->tenant_id);
            $site === null ?: rescue(fn () => $this->check($site, (int) $row->id));
        }

        return $rows->count();
    }

    private function name(string $typed): string
    {
        $name = mb_strtolower(trim($typed));
        $name = rtrim((string) preg_replace('~^https?://~', '', $name), '/. ');
        if (preg_match('/[^\x00-\x7F]/', $name)) {
            $name = function_exists('idn_to_ascii') ? (string) idn_to_ascii($name) : '';
        }
        if (strlen($name) > 240 || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $name) !== 1) {
            throw ValidationException::withMessages(['domain' => 'Type an address such as www.your-shop.com, without anything after it.']);
        }
        foreach ([...config('tenancy.central_domains'), (string) config('tenancy.platform_domain')] as $ours) {
            if ($ours !== '' && ($name === $ours || str_ends_with($name, '.'.$ours))) {
                throw ValidationException::withMessages(['domain' => 'This address is ours. Type one that you bought.']);
            }
        }

        return $name;
    }

    private function row(Tenant $site, int $id): object
    {
        return $this->table()->where('tenant_id', $site->id)->where('id', $id)->first() ?? abort(404);
    }

    private function table(): Builder
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('site_domains');
    }
}

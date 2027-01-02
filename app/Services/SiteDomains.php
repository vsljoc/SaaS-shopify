<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Calendar\BookingPage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use App\Services\Calendar\CalendarAccess;
use App\Services\Push\Alerts;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Addresses of their own for sites and booking pages. A name answers only after its owner proved it with a TXT record:
 * many names may lead to this server, and without the proof the first person to type one in would get somebody else's
 * visitors. An address under a domain the account proved (App\Services\WorkspaceDomains) needs no proof of its own.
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
        return rtrim('_site-check.'.$domain, '.');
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
        if ($this->taken($domain)) {
            throw ValidationException::withMessages(['domain' => 'This address already belongs to a site here.']);
        }
        // Under a domain of the account it needs no proof of its own, for those who may use that domain.
        $account = DB::connection(config('tenancy.database.central_connection'))->table('workspaces')->where('id', $site->workspace_id)->first();
        $over = $account === null ? null : app(WorkspaceDomains::class)->over((string) $account->id, $domain);
        if ($over !== null && app(CalendarAccess::class)->canManage($actor, $account)) {
            app(WorkspaceDomains::class)->open($over, $domain, $site);

            return $domain;
        }
        try {
            $this->limits->adding((string) $site->workspace_id, self::KEY, 'domain', fn () => $this->table()->insert(['tenant_id' => $site->id, 'domain' => $domain, 'token' => 'site-'.Str::lower(Str::random(32)), 'created_at' => now(), 'updated_at' => now()]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['domain' => 'You added this address already.']);
        }

        return $domain;
    }

    /** Does a site or a booking page answer at this address already? */
    public function taken(string $domain): bool
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('domains')->where('domain', $domain)->exists()
            || $this->table()->where('domain', $domain)->whereNotNull('verified_at')->exists();
    }

    /** @return string what was found, for the owner */
    public function check(Tenant $site, int $id): string
    {
        return $this->look($this->row($site, $id));
    }

    /** Looks at one address, whatever it opens. @return string what was found, for the owner */
    public function look(object $row): string
    {
        $what = $row->tenant_id !== null ? Tenant::query()->findOrFail($row->tenant_id) : BookingPage::query()->findOrFail($row->booking_page_id);
        $now = now();
        if (! $row->verified_at) {
            $over = $row->workspace_domain_id === null ? null : DB::connection(config('tenancy.database.central_connection'))->table('workspace_domains')->where('id', $row->workspace_domain_id)->first();
            if (! $over?->verified_at && ! in_array($row->token, $this->probe->txt(self::proof($row->domain)), true)) {
                $this->table()->where('id', $row->id)->update(['checked_at' => $now, 'updated_at' => $now]);

                return $over === null ? 'The TXT record is not there yet. After you add it, it can take up to an hour until it shows.' : 'First prove that '.$over->domain.' is yours, under Domains.';
            }
            if (! $this->claim($row, $what)) {
                return $row->domain.' already belongs to another site or booking page here.';
            }
        }
        // The certificate is asked for only when the name leads here, so this never calls on a stranger's computer.
        $here = array_intersect($this->probe->addresses($row->domain), $this->servers()) !== [];
        $safe = $here && $this->probe->secure($row->domain);
        $this->table()->where('id', $row->id)->update(['checked_at' => $now, 'updated_at' => $now, 'points_at' => $here ? ($row->points_at ?? $now) : null, 'secure_at' => $safe ? ($row->secure_at ?? $now) : null]);
        $this->lead($row, $what, $safe);
        if ($safe !== (bool) $row->secure_at) {
            $this->tell($row, $what, $safe);
        }

        return match (true) {
            $safe => $row->domain.' works.',
            $here => $row->domain.' leads here. Its security certificate is being made; that can take up to an hour.',
            default => $row->domain.' is yours. Now it still has to lead here: add the A record.',
        };
    }

    /** From here on it answers. False when somebody else has it. */
    private function claim(object $row, Tenant|BookingPage $what): bool
    {
        try {
            return DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($row, $what): bool {
                if ($what instanceof Tenant) {
                    $what->domains()->create(['domain' => $row->domain]);
                } elseif ($this->taken($row->domain)) {
                    return false;
                }
                $this->table()->where('id', $row->id)->update(['verified_at' => now()]);

                return true;
            });
        } catch (UniqueConstraintViolationException|\Stancl\Tenancy\Exceptions\DomainOccupiedByOtherTenantException) {
            return false;
        }
    }

    /** The first address that works becomes the one a site or booking page is known by. Links of a booking page never use one that stopped. */
    private function lead(object $row, Tenant|BookingPage $what, bool $safe): void
    {
        if ($safe && ! $what->main_domain && ($what instanceof BookingPage || $row->workspace_domain_id !== null)) {
            $what->forceFill(['main_domain' => $row->domain])->save();
        } elseif (! $safe && $what instanceof BookingPage && $what->main_domain === $row->domain) {
            $this->next($what, (int) $row->id);
        }
    }

    private function next(BookingPage $page, int $not): void
    {
        $page->forceFill(['main_domain' => $this->table()->where('booking_page_id', $page->getKey())->where('id', '<>', $not)->whereNotNull('secure_at')->orderBy('id')->value('domain')])->save();
    }

    private function tell(object $row, Tenant|BookingPage $what, bool $works): void
    {
        $name = $what instanceof Tenant ? $what->store_name : $what->title;
        $title = $row->domain.($works ? ' works' : ' does not work any more');
        $body = $works ? 'Visitors reach '.$name.' at your own address now.' : 'The address no longer leads to '.$name.'. Look at its DNS settings.';
        $what instanceof Tenant ? Alerts::site($what, 'sites', $title, $body, Alerts::path('sites.index'), 'domain-'.$row->id)
            : Alerts::account((string) $what->workspace_id, 'sites', $title, $body, Alerts::path('domains.index'), 'domain-'.$row->id);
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

    /** The same from the Domains screen, for whatever the address opens. */
    public function makeMain(object $row): void
    {
        if (! $row->verified_at || ! $row->secure_at) {
            throw ValidationException::withMessages(['address' => 'This address does not work yet. Check it first.']);
        }
        $what = $row->tenant_id !== null ? Tenant::query()->findOrFail($row->tenant_id) : BookingPage::query()->findOrFail($row->booking_page_id);
        $what->forceFill(['main_domain' => $row->domain])->save();
    }

    public function remove(User $actor, Tenant $site, int $id): string
    {
        Gate::forUser($actor)->authorize('manage', $site);
        $row = $this->row($site, $id);
        $this->drop($row);

        return $row->domain;
    }

    /** Takes an address away. What it opened stays at its first address. */
    public function drop(object $row): void
    {
        DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($row): void {
            $site = $row->tenant_id === null ? null : Tenant::query()->find($row->tenant_id);
            if ($site !== null && $row->verified_at) {
                $site->domains()->where('domain', $row->domain)->delete();
            }
            $this->table()->where('id', $row->id)->delete();
            if ($site !== null && $site->main_domain === $row->domain) {
                $site->update(['main_domain' => null]);
            }
            $page = $row->booking_page_id === null ? null : BookingPage::query()->find($row->booking_page_id);
            if ($page !== null && $page->main_domain === $row->domain) {
                $this->next($page, (int) $row->id);
            }
        });
    }

    /** Names that are proved and lead here: the server makes certificates for these. @return list<string> */
    public function leadingHere(): array
    {
        return $this->table()->leftJoin('tenants', 'tenants.id', '=', 'site_domains.tenant_id')->where(fn (Builder $q) => $q->where('tenants.status', 'active')->orWhereNotNull('site_domains.booking_page_id'))->whereNotNull('verified_at')->whereNotNull('points_at')->orderBy('site_domains.domain')->pluck('site_domains.domain')->all();
    }

    /** Looks again at names that are not ready, and at ready ones once a day. */
    public function checkAll(): int
    {
        $rows = $this->table()->where('created_at', '>', now()->subDays(60))->where(fn (Builder $q) => $q->whereNull('secure_at')->orWhere('checked_at', '<', now()->subDay()))
            ->orWhere(fn (Builder $q) => $q->whereNotNull('verified_at')->where('checked_at', '<', now()->subDay()))->orderBy('checked_at')->limit(100)->get();
        foreach ($rows as $row) {
            if ($row->tenant_id === null || Tenant::query()->where('status', 'active')->whereKey($row->tenant_id)->exists()) {
                rescue(fn () => $this->look($row));
            }
        }

        return $rows->count() + app(WorkspaceDomains::class)->checkWaiting();
    }

    /** A plain host name made from what somebody typed or pasted. */
    public function name(string $typed, string $field = 'domain'): string
    {
        $name = mb_strtolower(trim($typed));
        $name = rtrim((string) preg_replace('~^https?://~', '', $name), '/. ');
        if (preg_match('/[^\x00-\x7F]/', $name)) {
            $name = function_exists('idn_to_ascii') ? (string) idn_to_ascii($name) : '';
        }
        if (strlen($name) > 240 || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $name) !== 1) {
            throw ValidationException::withMessages([$field => 'Type an address such as www.your-shop.com, without anything after it.']);
        }
        foreach ([...config('tenancy.central_domains'), (string) config('tenancy.platform_domain')] as $ours) {
            if ($ours !== '' && ($name === $ours || str_ends_with($name, '.'.$ours))) {
                throw ValidationException::withMessages([$field => 'This address is ours. Type one that you bought.']);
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

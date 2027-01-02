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
use Illuminate\Support\Carbon;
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

    /** An address that worked is given up only after it was missed this many times in a row. */
    public const PATIENCE = 3;

    /** What can stand in the way of an address, in words for its owner. The first seven come from site-domains.sh. */
    public const PROBLEMS = [
        'unreachable' => 'The certificate could not be made: the address did not answer from outside. Remove other A and AAAA records for it, and turn off a proxy such as the orange cloud of Cloudflare.',
        'dns' => 'The certificate could not be made: the name servers of the domain gave no clear answer. Look at the A record, and ask the company where you bought the domain if it goes on.',
        'caa' => 'A CAA record of the domain forbids our certificates. Add letsencrypt.org to it, or remove it.',
        'limited' => 'Too many certificates were asked for this domain lately. We try again by ourselves.',
        'failed' => 'The certificate could not be made yet. We try again by ourselves.',
        'refused' => 'Our server could not take this address. Please write to us.',
        'used' => 'This address is in use for something else on our server. Please write to us.',
        'mixed' => 'The address also leads to another server. Keep only our A record for it and remove other A and AAAA records.',
    ];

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
        return $this->ours() ?? [];
    }

    /** Null when our own address could not be looked up. @return list<string>|null */
    private function ours(): ?array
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
            if (! $over?->verified_at && ! in_array($row->token, $this->probe->txt(self::proof($row->domain)) ?? [], true)) {
                $this->table()->where('id', $row->id)->update(['checked_at' => $now, 'updated_at' => $now, 'next_check_at' => self::later($row)]);

                return $over === null ? 'The TXT record is not there yet. After you add it, it can take up to an hour until it shows.' : 'First prove that '.$over->domain.' is yours, under Domains.';
            }
            if (! $this->claim($row, $what)) {
                return $row->domain.' already belongs to another site or booking page here.';
            }
        }
        // The certificate is asked for only when the name leads here, so this never calls on a stranger's computer.
        $found = $this->probe->addresses($row->domain);
        $ours = $this->ours();
        $known = $found !== null && $ours !== null && $ours !== [];
        $here = $known && array_intersect($found, $ours) !== [];
        $safe = $here && $this->probe->secure($row->domain);
        // One missed answer is no reason to take a working address away from its visitors.
        $missed = $safe ? 0 : min((int) $row->missed + 1, 1000);
        if (! $safe && ($row->secure_at || ($row->points_at && ! $here)) && (! $known || $missed < self::PATIENCE)) {
            $this->table()->where('id', $row->id)->update(['checked_at' => $now, 'updated_at' => $now, 'missed' => $known ? $missed : (int) $row->missed, 'next_check_at' => $now->copy()->addMinutes(10)]);

            return 'We could not reach '.$row->domain.' just now. It stays connected, and we look again in ten minutes.';
        }
        $problem = match (true) {
            $safe, ! $here => null,
            array_diff($found, $ours) !== [] => 'mixed',
            default => $row->problem === 'mixed' ? null : $row->problem,
        };
        $this->table()->where('id', $row->id)->update(['checked_at' => $now, 'updated_at' => $now, 'points_at' => $here ? ($row->points_at ?? $now) : null, 'secure_at' => $safe ? ($row->secure_at ?? $now) : null,
            'missed' => $row->secure_at || $row->points_at ? $missed : 0, 'problem' => $problem,
            // Spread over the day, so that names added together are not all looked at together.
            'next_check_at' => $safe ? $now->copy()->addMinutes(random_int(1200, 1440)) : self::later($row, $here !== (bool) $row->points_at || ! $row->verified_at)]);
        $this->lead($row, $what, $safe);
        if ($safe !== (bool) $row->secure_at) {
            $this->tell($row, $what, $safe);
        }

        return match (true) {
            $safe => $row->domain.' works.',
            $problem !== null => $row->domain.' does not work yet. '.self::PROBLEMS[$problem],
            $here => $row->domain.' leads here. Its security certificate is being made; that can take up to an hour.',
            ! $known => $row->domain.' is yours. We could not look up where it leads just now, and try again soon.',
            default => $row->domain.' is yours. Now it still has to lead here: add the A record.',
        };
    }

    /** Often at first, when records are being added, and less often the longer nothing changes. */
    public static function later(object $row, bool $progress = false): Carbon
    {
        $still = Carbon::parse(max((string) $row->created_at, (string) ($row->verified_at ?? ''), (string) ($row->points_at ?? '')))->diffInHours(now());

        return now()->addMinutes($progress || $still < 24 ? 10 : ($still < 24 * 7 ? 60 : 360));
    }

    /**
     * What site-domains.sh tells about the certificates, one "name word" a line. A word we do not know is left out.
     *
     * @param  iterable<string>  $lines
     */
    public function certificates(iterable $lines): int
    {
        $taken = 0;
        foreach ($lines as $line) {
            [$name, $word] = explode(' ', trim($line), 2) + [1 => ''];
            $row = $word === 'ok' || isset(self::PROBLEMS[$word]) ? $this->table()->where('domain', $name)->whereNotNull('verified_at')->first() : null;
            if ($row === null) {
                continue;
            }
            // A new certificate is looked at with the next turn. What goes wrong with an address that works is not its owner's to solve.
            $this->table()->where('id', $row->id)->when($word !== 'ok', fn (Builder $q) => $q->whereNull('secure_at'))
                ->update($word === 'ok' ? ['problem' => null, 'next_check_at' => now()] : ['problem' => $word]);
            $taken++;
        }

        return $taken;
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

    /**
     * Looks again at the names whose turn it is: those never looked at first, then who waits longest. Each turn is used up
     * before the look, so a name that fails goes to the back and the others get theirs. Stops when its time is over.
     */
    public function checkAll(int $seconds = 240): int
    {
        $until = microtime(true) + $seconds;
        $domains = app(WorkspaceDomains::class)->checkWaiting($until - $seconds / 2);
        $due = $this->table()->where(fn (Builder $q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNotNull('verified_at')->orWhere('created_at', '>', now()->subDays(60)))
            // The pages of a site that is switched off are not open, so there is nothing to look at.
            ->where(fn (Builder $q) => $q->whereNotNull('booking_page_id')->orWhereIn('tenant_id', $this->db()->table('tenants')->where('status', 'active')->select('id')))
            ->orderByRaw('case when next_check_at is null then 0 else 1 end')->orderBy('next_check_at')->orderBy('id')->limit(2000)->pluck('id');

        return $domains + self::turns($due, $until, $this->table(...), fn (object $row) => $this->look($row));
    }

    /** One turn for each row, as long as there is time. What goes wrong with one does not stop the others. */
    public static function turns(iterable $ids, float $until, \Closure $table, \Closure $look): int
    {
        $done = 0;
        foreach ($ids as $id) {
            if (microtime(true) >= $until) {
                break;
            }
            $row = $table()->where('id', $id)->first();
            if ($row === null) {
                continue;
            }
            $table()->where('id', $id)->update(['next_check_at' => now()->addMinutes(30)]);
            rescue(fn () => $look($row));
            $done++;
        }

        return $done;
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
        return $this->db()->table('site_domains');
    }

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}

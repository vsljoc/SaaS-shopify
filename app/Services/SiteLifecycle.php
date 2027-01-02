<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inventory\Channel;
use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SiteNews;
use App\Services\Ai\WidgetDeployments;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\Channels;
use App\Support\SiteMembers;
use App\Support\TenantMigrator;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What can happen to a whole site: the platform takes it offline and back, its owner deletes it or gives it to somebody
 * else. Deleting takes it offline at once; for KEEP_DAYS the owner can bring it back, then purgeDue() removes it for good.
 */
final class SiteLifecycle
{
    public const KEEP_DAYS = 30;

    public const SUSPENDED = 'suspended';

    public const CLOSED = 'closed';

    public function __construct(
        private readonly OwnSite $own,
        private readonly PlanLimits $limits,
        private readonly AuditLog $audit,
        private readonly TwoStepSignIn $steps,
    ) {}

    /** The platform's own website and the workspaces of templates are not anybody's site. */
    public function special(Tenant $site): bool
    {
        return $this->own->is($site) || SiteTemplate::query()->where('workspace_tenant_id', $site->getKey())->exists();
    }

    public function owns(User $user, Tenant $site): bool
    {
        return (int) $site->owner_id === (int) $user->getKey();
    }

    // ---- By the platform -------------------------------------------------------------------------

    public function suspend(Tenant $site, string $reason): void
    {
        $this->change($site, 'active', ['status' => self::SUSPENDED, 'suspended_at' => now(), 'suspended_reason' => $reason], 'Only a site that is in use can be taken offline.');
        $this->tell($site, $site->store_name.' was taken offline', ['We took '.$site->store_name.' offline. Visitors see that it is not available, and nobody can change it.', 'Why: '.$reason, 'Nothing was deleted. Write to us when this is solved or if you think it is a mistake.']);
    }

    public function resume(Tenant $site): void
    {
        $this->change($site, self::SUSPENDED, ['status' => 'active', 'suspended_at' => null, 'suspended_reason' => null], 'This site is not taken offline.');
        $this->tell($site, $site->store_name.' is back online', [$site->store_name.' is online again, just as it was.']);
    }

    // ---- By the owner ----------------------------------------------------------------------------

    public function close(User $owner, Tenant $site, string $password, string $name): void
    {
        abort_unless($this->owns($owner, $site) && ! $this->special($site), 404);
        $this->steps->needPassword($owner, $password);
        if (mb_strtolower(trim($name)) !== mb_strtolower(trim((string) $site->store_name))) {
            throw ValidationException::withMessages(['name' => 'Type the name of the site exactly: '.$site->store_name.'.']);
        }
        $this->db()->transaction(function () use ($site): void {
            $this->change($site, 'active', ['status' => self::CLOSED, 'closed_at' => now()], 'This site can’t be deleted now.');
            $this->leave((string) $site->workspace_id);
            $this->db()->table('site_handovers')->where('tenant_id', $site->getKey())->whereNull('accepted_at')->delete();
        });
        $this->tell($site, $site->store_name.' was deleted', [$site->store_name.' is offline. Until '.$this->goneOn($site->refresh())->local()->format('j F Y').' you can bring it back from your list of sites. After that day everything in it is gone for good.'], ['Your sites', route('sites.index')]);
    }

    public function goneOn(Tenant $site): \Illuminate\Support\Carbon
    {
        return $site->closed_at->copy()->addDays(self::KEEP_DAYS);
    }

    public function restore(User $owner, Tenant $site): void
    {
        abort_unless($this->owns($owner, $site), 404);
        if (($why = $this->limits->siteRefusal($owner)) !== null) {
            throw ValidationException::withMessages(['site' => $why]);
        }
        $this->change($site, self::CLOSED, ['status' => 'active', 'closed_at' => null], 'This site is gone already.');
    }

    /** Removes for good what was deleted long enough ago. @return list<string> the addresses */
    public function purgeDue(): array
    {
        $gone = [];
        foreach (Tenant::query()->where('status', self::CLOSED)->where('closed_at', '<=', now()->subDays(self::KEEP_DAYS))->pluck('id') as $id) {
            if (($host = $this->purge((string) $id)) !== null) {
                $gone[] = $host;
            }
        }

        return $gone;
    }

    private function purge(string $id): ?string
    {
        $host = $this->db()->transaction(function () use ($id): ?string {
            $site = Tenant::query()->lockForUpdate()->find($id);
            // Looked at again under the lock: the owner may have brought it back a moment ago.
            if ($site === null || $site->status !== self::CLOSED || $site->closed_at->gt(now()->subDays(self::KEEP_DAYS)) || $this->special($site)) {
                return null;
            }
            if ($this->db()->getDriverName() === 'pgsql') {
                app(TenantMigrator::class)->assertSafe($this->db(), $site);
            }
            app(WidgetDeployments::class)->detach($site);
            $this->db()->table('cal_booking_page_sites')->where('tenant_id', $id)->delete();
            $this->db()->table('inv_listings')->whereIn('channel_id', $this->db()->table('inv_channels')->select('id')->where('tenant_id', $id))->delete();
            $this->db()->table('inv_channels')->where('tenant_id', $id)->whereNull('removed_at')->update(['removed_at' => now(), 'status' => 'paused']);
            $this->audit->add('site.gone', 'Removed for good, '.self::KEEP_DAYS.' days after it was deleted', $site);
            $host = (string) $site->platform_host;
            $site->delete(); // Drops its schema too (TenancyServiceProvider).

            return $host;
        });
        if ($host !== null && Str::isUuid($id)) {
            Storage::disk('public')->deleteDirectory('sites/'.$id);
            File::deleteDirectory(storage_path(config('tenancy.filesystem.suffix_base').$id));
        }

        return $host;
    }

    // ---- To somebody else ------------------------------------------------------------------------

    public function offer(User $owner, Tenant $site, string $password, string $email, bool $stays): void
    {
        abort_unless($this->owns($owner, $site) && $site->status === 'active' && ! $this->special($site), 404);
        $this->steps->needPassword($owner, $password);
        $email = mb_strtolower(trim($email));
        if ($email === mb_strtolower($owner->email)) {
            throw ValidationException::withMessages(['email' => 'This is your own address.']);
        }
        $token = bin2hex(random_bytes(32));
        $this->db()->transaction(function () use ($owner, $site, $email, $stays, $token): void {
            $this->db()->table('site_handovers')->where('tenant_id', $site->getKey())->whereNull('accepted_at')->delete();
            $this->db()->table('site_handovers')->insert(['tenant_id' => $site->getKey(), 'from_user_id' => $owner->getKey(), 'email' => $email, 'stays' => $stays,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
        });
        Notification::route('mail', $email)->notify(new SiteNews($owner->name.' wants to give you '.$site->store_name, [
            $owner->name.' wants to hand over '.$site->store_name.' ('.$site->platform_host.') to you.',
            'The link works for seven days. Sign in or sign up with this email address first.',
        ], ['Look at it', route('handover.show', ['token' => $token])]));
    }

    public function offered(Tenant $site): ?object
    {
        return $this->db()->table('site_handovers')->where('tenant_id', $site->getKey())->whereNull('accepted_at')->where('expires_at', '>', now())->first();
    }

    public function withdraw(User $owner, Tenant $site): void
    {
        abort_unless($this->owns($owner, $site), 404);
        $this->db()->table('site_handovers')->where('tenant_id', $site->getKey())->whereNull('accepted_at')->delete();
    }

    /** What the signed-in person may take over with this link, or null: nothing is said about the site then. */
    public function find(User $user, string $token): ?object
    {
        $row = preg_match('/\A[a-f0-9]{64}\z/', $token) === 1 ? $this->db()->table('site_handovers')->where('token_hash', hash('sha256', $token))->first() : null;
        if ($row === null || $row->accepted_at !== null || now()->gte($row->expires_at) || $row->email !== mb_strtolower($user->email) || ! $user->hasVerifiedEmail()) {
            return null;
        }
        $site = Tenant::query()->find($row->tenant_id);
        // The one who offered it must still own it.
        if ($site === null || $site->status !== 'active' || (int) $site->owner_id !== (int) $row->from_user_id) {
            return null;
        }
        $row->site = $site;
        $row->from = User::query()->whereKey($row->from_user_id)->value('name');

        return $row;
    }

    /** Why this person can't have one more site, or null. The plan of the old owner does not come along. */
    public function refusal(User $user): ?string
    {
        if (! $user->can('provision-tenant')) {
            return 'This account can’t own sites.';
        }

        return $this->limits->siteRefusal($user);
    }

    public function accept(User $user, string $token): Tenant
    {
        return $this->db()->transaction(function () use ($user, $token): Tenant {
            $row = $this->find($user, $token);
            abort_if($row === null, 404);
            $site = Tenant::query()->whereKey($row->site->getKey())->lockForUpdate()->firstOrFail();
            abort_unless((int) $site->owner_id === (int) $row->from_user_id && $site->status === 'active', 404);
            if (($why = $this->refusal($user)) !== null) {
                throw ValidationException::withMessages(['site' => $why]);
            }
            // Somebody else may have accepted it in the same moment.
            abort_unless($this->db()->table('site_handovers')->where('id', $row->id)->whereNull('accepted_at')->update(['accepted_at' => now()]) === 1, 404);
            $this->move($site, (int) $row->from_user_id, $user, (bool) $row->stays);
            $this->audit->add('site.handover', 'Handed over by '.$row->from.' to '.$user->name, $site, $user);
            $old = User::query()->find($row->from_user_id);
            rescue(fn () => $old?->notify(new SiteNews($site->store_name.' has a new owner', [$user->name.' took over '.$site->store_name.'. '.($row->stays ? 'You are still on its team.' : 'You can’t open it any more.'), 'Your plan, chatbots, booking pages and stock stay with you and are no longer on this site.'])));

            return $site;
        });
    }

    /**
     * Only the site goes: its pages, products, orders, customers and team. The plan, credits, chatbot, booking pages and
     * stock of the old owner stay in the old owner's account, so they are taken off the site.
     */
    private function move(Tenant $site, int $from, User $to, bool $stays): void
    {
        $old = (string) $site->workspace_id;
        $account = app(Accounts::class)->of($to)->id;
        app(WidgetDeployments::class)->detach($site);
        $this->db()->table('cal_booking_page_sites')->where('tenant_id', $site->getKey())->delete();
        foreach (Channel::query()->where('tenant_id', $site->getKey())->whereNull('removed_at')->get() as $channel) {
            app(Channels::class)->disconnect($channel);
        }
        // Who was invited by the old owner was not invited by the new one.
        $this->db()->table('workspace_invitations')->where('tenant_id', $site->getKey())->whereNull('accepted_at')->delete();
        // Its addresses go with it; the domain they were under stays with who proved it.
        $this->db()->table('site_domains')->where('tenant_id', $site->getKey())->update(['workspace_domain_id' => null]);
        $site->update(['owner_id' => $to->getKey(), 'workspace_id' => $account]);
        $stays ? SiteMembers::put($site, $from, 'admin') : SiteMembers::of($site)->where('user_id', $from)->delete();
        SiteMembers::put($site, (int) $to->getKey(), 'owner');
        $this->leave($old);
    }

    /** A workspace that was only there for one site has nothing left to pay for. The plan of an account goes on. */
    private function leave(string $workspace): void
    {
        if ($this->db()->table('workspaces')->where('id', $workspace)->whereNull('account_user_id')->exists() && ! Tenant::query()->where('workspace_id', $workspace)->where('status', '<>', self::CLOSED)->exists()) {
            $this->stopRenewing($workspace);
        }
    }

    // ---- Accounts --------------------------------------------------------------------------------

    public function suspendPerson(User $user, string $reason, bool $sitesToo): int
    {
        if ($user->isSuperAdmin()) {
            throw ValidationException::withMessages(['reason' => 'A platform owner can’t be locked out here.']);
        }
        $user->forceFill(['suspended_at' => now(), 'suspended_reason' => $reason, 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->getKey())->delete();
        }
        rescue(fn () => $user->notify(new SiteNews('Your account is locked', ['You can’t sign in to '.config('platform.name').' at the moment.', 'Why: '.$reason, 'Nothing was deleted. Write to us if you think it is a mistake.'])));
        $sites = $sitesToo ? $this->sitesOf($user)->where('status', 'active') : collect();
        $sites->each(fn (Tenant $site) => $this->suspend($site, $reason));

        return $sites->count();
    }

    public function resumePerson(User $user): void
    {
        $user->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
    }

    /** @return Collection<int, Tenant> the sites this person owns */
    public function sitesOf(User $user): Collection
    {
        return Tenant::query()->where('owner_id', $user->getKey())->orderBy('created_at')->get()->reject($this->special(...))->values();
    }

    // ----------------------------------------------------------------------------------------------

    private function change(Tenant $site, string $from, array $to, string $otherwise): void
    {
        abort_if($this->special($site), 404);
        // Only from the state it was seen in, so two people at once can't undo each other.
        if (Tenant::query()->whereKey($site->getKey())->where('status', $from)->update($to + ['updated_at' => now()]) !== 1) {
            throw ValidationException::withMessages(['site' => $otherwise]);
        }
        $site->refresh();
    }

    private function stopRenewing(string $workspace): void
    {
        $this->db()->table('billing_subscriptions')->where('workspace_id', $workspace)->where('auto_renew', true)->update(['auto_renew' => false, 'updated_at' => now()]);
    }

    private function tell(Tenant $site, string $subject, array $lines, ?array $action = null): void
    {
        \App\Services\Push\Alerts::people([(int) $site->owner_id], 'sites', $subject, (string) ($lines[0] ?? ''), \App\Services\Push\Alerts::path('sites.index'), 'site-'.$site->getKey());
        rescue(fn () => User::query()->find($site->owner_id)?->notify(new SiteNews($subject, $lines, $action)));
    }

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}

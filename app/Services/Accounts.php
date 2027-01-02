<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The one account of a person: the workspace their calendar, chatbots, stock, credits and plan are in. It is written
 * down (workspaces.account_user_id), so adding, renaming or deleting a site never changes which one opens.
 */
final class Accounts
{
    /** Something in one of these means a workspace is in use. */
    private const IN_USE = ['cal_bookings', 'cal_event_types', 'ai_assistants', 'inv_items', 'inv_channels', 'cal_booking_pages'];

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** Null when this person has none yet. */
    public function find(int $userId): ?object
    {
        return $this->db()->table('workspaces')->where('account_user_id', $userId)->first();
    }

    /** Where something of this workspace is now: the account it was moved into, or still itself. */
    public function current(string $workspace): string
    {
        return (string) ($this->db()->table('workspaces')->where('id', $workspace)->value('merged_into') ?? $workspace);
    }

    /** An account with what was moved into it: a few things, such as a second calendar connection, stay where they were. @return list<string> */
    public function parts(string $account): array
    {
        return [$account, ...$this->db()->table('workspaces')->where('merged_into', $account)->pluck('id')->all()];
    }

    /** Chosen among the workspaces they own, or made, the first time. */
    public function of(User $user): object
    {
        return $this->find((int) $user->getKey()) ?? $this->db()->transaction(function () use ($user): object {
            $id = (int) $user->getKey();
            // One at a time for each person, so two requests at once cannot make two.
            $this->db()->table('users')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($found = $this->find($id)) {
                return $found;
            }
            if ($chosen = $this->choose($id)) {
                $this->db()->table('workspaces')->where('id', $chosen->id)->update(['account_user_id' => $id, 'updated_at' => now()]);

                return $this->find($id);
            }
            $workspace = (string) Str::uuid();
            $this->db()->table('workspaces')->insert(['id' => $workspace, 'owner_id' => $id, 'account_user_id' => $id, 'name' => mb_substr((string) $user->name, 0, 120), 'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('workspace_memberships')->insert(['workspace_id' => $workspace, 'user_id' => $id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);

            return $this->find($id);
        });
    }

    /**
     * Gives accounts the name people know them by: the name of the person. The old name of a workspace was the name of a
     * site, or "… workspace", and is not shown anywhere any more.
     *
     * @param  Collection<int, object>  $accounts
     * @return Collection<int, object>
     */
    public function named(Collection $accounts): Collection
    {
        $names = $this->db()->table('users')->whereIn('id', $accounts->pluck('owner_id')->unique()->all())->pluck('name', 'id');

        return $accounts->each(static function (object $a) use ($names): void {
            $a->name = (string) ($names[$a->owner_id] ?? $a->name);
        })->sortBy(static fn (object $a): string => mb_strtolower($a->name))->values();
    }

    /** What would become the account, without writing anything: one with a plan first, then one in use, then the oldest. */
    public function choose(int $userId): ?object
    {
        $owned = $this->owned($userId);
        if ($owned->count() < 2) {
            return $owned->first();
        }
        $ids = $owned->pluck('id')->all();
        $paid = $this->has('billing_subscriptions') ? $this->db()->table('billing_subscriptions')->whereIn('workspace_id', $ids)->whereIn('status', ['active', 'trialing', 'past_due'])
            ->where('period_ends_at', '>', now())->pluck('workspace_id')->flip() : collect();
        $used = collect(self::IN_USE)->filter($this->has(...))
            ->flatMap(fn (string $table) => $this->db()->table($table)->whereIn('workspace_id', $ids)->distinct()->pluck('workspace_id'))->countBy();

        return $owned->sort(static fn (object $a, object $b): int => [$paid->has($b->id), $used[$b->id] ?? 0, $a->created_at, $a->id] <=> [$paid->has($a->id), $used[$a->id] ?? 0, $b->created_at, $b->id])->first();
    }

    /** Their workspaces, oldest first, without emptied ones and those behind templates and the platform's own website. @return Collection<int, object> */
    public function owned(int $userId): Collection
    {
        return $this->db()->table('workspaces')->where('owner_id', $userId)->whereNull('merged_into')->whereNotIn('id', $this->platformWorkspaces())->orderBy('created_at')->orderBy('id')->get();
    }

    /** Workspaces behind templates and the platform's own website: nobody's account. @return list<string> */
    public function platformWorkspaces(): array
    {
        if (! $this->has('tenants')) {
            return [];
        }
        $sites = $this->has('site_templates') ? $this->db()->table('site_templates')->whereNotNull('workspace_tenant_id')->pluck('workspace_tenant_id')->all() : [];
        $own = $this->has('platform_settings') ? app(OwnSite::class)->id() : null;
        if ($own !== null) {
            $sites[] = $own;
        }

        return $sites === [] ? [] : $this->db()->table('tenants')->whereIn('id', $sites)->whereNotNull('workspace_id')->pluck('workspace_id')->all();
    }

    private function has(string $table): bool
    {
        return Schema::connection($this->db()->getName())->hasTable($table);
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Accounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Read only: what every person has spread over several workspaces, before it is brought together in one account. */
class AccountReport extends Command
{
    protected $signature = 'accounts:report {--all : Also list people who have one workspace or none}';

    protected $description = 'Shows the workspaces, sites, plans and team members of every person. Changes nothing.';

    /** What may not exist twice in one account: table => columns. */
    private const SAME = ['cal_event_types' => ['slug'], 'cal_contacts' => ['email'], 'inv_items' => ['sku'], 'ai_chat_teams' => ['name'], 'cal_connections' => ['user_id', 'provider']];

    public function handle(Accounts $accounts): int
    {
        $db = DB::connection(config('tenancy.database.central_connection'));
        $rows = [];
        foreach (User::query()->whereIn('id', $db->table('workspaces')->select('owner_id'))->orderBy('id')->lazyById() as $user) {
            $owned = $accounts->owned((int) $user->getKey());
            if ($owned->count() < 2 && ! $this->option('all')) {
                continue;
            }
            $ids = $owned->pluck('id')->all();
            $same = 0;
            foreach (self::SAME as $table => $columns) {
                $same += $db->table($table)->whereIn('workspace_id', $ids)->groupBy($columns)->havingRaw('count(distinct workspace_id) > 1')->select($columns)->get()->count();
            }
            $rows[] = [$user->getKey(), count($ids), $db->table('tenants')->whereIn('workspace_id', $ids)->count(),
                $db->table('billing_subscriptions')->whereIn('workspace_id', $ids)->whereIn('status', ['active', 'trialing'])->where('period_ends_at', '>', now())->count(),
                $db->table('workspace_memberships')->whereIn('workspace_id', $ids)->where('user_id', '<>', $user->getKey())->distinct()->count('user_id'), $same,
                ($accounts->find((int) $user->getKey()) ?? $accounts->choose((int) $user->getKey()))?->id ?? '-'];
        }
        $this->table(['Person', 'Workspaces', 'Sites', 'Current plans', 'Team members', 'Names used twice', 'Account'], $rows);
        $this->info(count($rows).' people listed. Nothing was changed.');

        return self::SUCCESS;
    }
}

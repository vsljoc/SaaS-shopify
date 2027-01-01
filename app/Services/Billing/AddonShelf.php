<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\BillingAddon;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the platform owner does with add-ons. Buyers keep what they bought (Addons), so an add-on can change at any time. */
final class AddonShelf
{
    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function list(): Collection
    {
        return BillingAddon::query()->orderByDesc('repeats')->orderBy('monthly_minor')->orderBy('once_minor')->orderBy('name')->get();
    }

    /** How many sites have each one now, and for what is paid once, how many bought it. @return array<string, int> */
    public function buyers(): array
    {
        return $this->db()->table('billing_workspace_addons')->whereNotNull('addon_id')->where(fn ($q) => $q->where('repeats', false)->orWhere('period_ends_at', '>', now()))
            ->groupBy('addon_id')->selectRaw('addon_id, count(distinct workspace_id) as many')->pluck('many', 'addon_id')->map(static fn ($many): int => (int) $many)->all();
    }

    /** Services that were paid and not done yet, the oldest first. */
    public function toDo(): Collection
    {
        return $this->db()->table('billing_workspace_addons as h')->join('workspaces as w', 'w.id', '=', 'h.workspace_id')->join('users as u', 'u.id', '=', 'w.owner_id')
            ->whereNull('h.feature_key')->whereNull('h.done_at')->orderBy('h.created_at')->limit(100)->get(['h.id', 'h.name', 'h.quantity', 'h.repeats', 'h.created_at', 'w.name as workspace', 'u.name as buyer', 'u.email']);
    }

    public function done(string $held): bool
    {
        return $this->db()->table('billing_workspace_addons')->where('id', $held)->whereNull('feature_key')->whereNull('done_at')->update(['done_at' => now(), 'updated_at' => now()]) === 1;
    }

    public function copy(BillingAddon $addon): BillingAddon
    {
        $copy = $addon->replicate(['active']);
        $name = mb_substr($addon->name, 0, 108);
        $copy->name = $name.' (copy)';
        for ($n = 2; BillingAddon::query()->where('name', $copy->name)->exists(); $n++) {
            $copy->name = $name.' (copy '.$n.')';
        }
        $copy->save();

        return $copy;
    }

    /** Returns how many sites still pay for it; then nothing happens. */
    public function delete(BillingAddon $addon): int
    {
        return $this->db()->transaction(function () use ($addon): int {
            $in = $this->db()->table('billing_workspace_addons')->where('addon_id', $addon->id)->where('period_ends_at', '>', now())->distinct()->count('workspace_id');
            if ($in === 0) {
                $addon->delete();
            }

            return $in;
        });
    }
}

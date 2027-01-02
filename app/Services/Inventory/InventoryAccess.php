<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Calendar\CalendarAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Whose stock a request is about. Only owners and admins of a workspace see and change it. */
final class InventoryAccess
{
    public function __construct(private readonly CalendarAccess $access) {}

    /**
     * The chosen workspace; without a choice the person's own account, unless their stock is still kept in another one.
     */
    public function workspace(Request $request): object
    {
        $request->validate(['workspace' => ['nullable', 'uuid']]);
        $user = $request->user();
        if ($request->filled('workspace')) {
            return $this->managed($user, (string) $request->input('workspace'));
        }
        $mine = $this->manageable($user);
        $used = $this->used($mine->pluck('id')->all());
        $own = app(Accounts::class)->find((int) $user->id);
        $workspace = ($own && $used->has($own->id) ? $own : null)
            ?? $mine->first(static fn (object $w): bool => $used->has($w->id) && (int) $w->owner_id === (int) $user->id)
            ?? $mine->first(static fn (object $w): bool => $used->has($w->id) && ! $user->isSuperAdmin())
            ?? $own ?? $mine->firstWhere('owner_id', $user->id) ?? ($user->isSuperAdmin() ? null : $mine->first()) ?? $this->access->workspace($user, null);
        if (! $this->access->canManage($user, $workspace)) {
            throw new HttpResponseException(response()->view('inventory.no-access'));
        }

        return $workspace;
    }

    /** A workspace by id: 404 when this person does not manage it. */
    public function managed(User $user, string $workspaceId): object
    {
        $workspace = $this->access->workspace($user, $workspaceId);
        abort_unless($this->access->canManage($user, $workspace), 404);

        return $workspace;
    }

    /**
     * What can be chosen: this person's own stock, when they have one, and that of other people they help. Nobody chooses
     * among their own: there is one stock for all their stores.
     */
    public function choices(User $user, object $current): Collection
    {
        $mine = $this->manageable($user);
        $used = $this->used($mine->pluck('id')->all());

        $me = (int) $user->id;
        $own = (int) $current->owner_id === $me ? $current : $mine->filter(static fn (object $w): bool => (int) $w->owner_id === $me && $used->has($w->id))->sortByDesc(static fn (object $w): bool => (int) $w->account_user_id === $me)->first();

        return $mine->filter(static fn (object $w): bool => $w->id === $current->id || $w->id === $own?->id || (! $user->isSuperAdmin() && (int) $w->owner_id !== $me))->values();
    }

    private function manageable(User $user): Collection
    {
        return collect($this->access->workspaces($user))->filter(fn (object $w): bool => $this->access->canManage($user, $w))->values();
    }

    private function used(array $workspaceIds): Collection
    {
        return Channel::query()->connected()->whereIn('workspace_id', $workspaceIds)->distinct()->pluck('workspace_id')
            ->merge(Item::query()->whereIn('workspace_id', $workspaceIds)->distinct()->pluck('workspace_id'))->flip();
    }
}

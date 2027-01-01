<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Place;
use App\Models\Inventory\Purchase;
use App\Services\Billing\PlanLimits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The places a seller keeps stock at. How pieces come and go there is StockBook's work. */
final class Places
{
    public const MOST = 50;

    public const LIMIT = 'inventory.places';

    public function __construct(private readonly StockBook $book, private readonly PlanLimits $limits) {}

    /** The places in use, the main one first; none while everything is in one place. @return Collection<int, Place> */
    public function all(string $workspaceId): Collection
    {
        return Place::query()->live()->where('workspace_id', $workspaceId)->inOrder()->get();
    }

    /** One of this seller's places, or null. */
    public function find(string $workspaceId, ?int $id): ?Place
    {
        return $id === null ? null : Place::query()->live()->where('workspace_id', $workspaceId)->find($id);
    }

    /** Adds a place. The first time the one the stock is at now gets its name too, and stays the main one. */
    public function add(string $workspaceId, string $name, ?string $note, ?string $mainName = null): Place
    {
        return $this->limits->adding($workspaceId, self::LIMIT, 'name', function () use ($workspaceId, $name, $note, $mainName): Place {
            $places = $this->all($workspaceId);
            if ($places->count() >= self::MOST) {
                throw ValidationException::withMessages(['name' => 'You have '.self::MOST.' places. That is the most there can be.']);
            }
            if ($places->isEmpty()) {
                $places->push(Place::create(['workspace_id' => $workspaceId, 'name' => trim((string) $mainName) ?: 'Main place', 'is_main' => true]));
            }
            $this->free($places, $name);

            return Place::create(['workspace_id' => $workspaceId, 'name' => trim($name), 'note' => $note]);
        });
    }

    public function update(Place $place, string $name, ?string $note): void
    {
        $this->free($this->all($place->workspace_id)->where('id', '<>', $place->id), $name);
        $place->update(['name' => trim($name), 'note' => $note]);
    }

    /** From now on this one has whatever is not said to be somewhere else. No piece moves. */
    public function makeMain(Place $place): void
    {
        $this->book->db()->transaction(function () use ($place): void {
            $db = $this->book->db();
            $items = Item::query()->where('workspace_id', $place->workspace_id)->select('id');
            (clone $items)->orderBy('id')->lockForUpdate()->pluck('id');
            $main = Place::query()->live()->where('workspace_id', $place->workspace_id)->where('is_main', true)->lockForUpdate()->firstOrFail();
            if ($main->id === $place->id) {
                return;
            }
            // The old main place gets rows of its own for what it has; the new one needs none any more.
            $rest = 'i.on_hand - coalesce((select sum(s.on_hand) from inv_place_stock s where s.item_id = i.id), 0)';
            $db->table('inv_place_stock')->insertUsing(['item_id', 'place_id', 'on_hand'], $db->table('inv_items as i')->where('i.workspace_id', $place->workspace_id)->whereRaw($rest.' <> 0')->selectRaw('i.id, '.$main->id.', '.$rest));
            $db->table('inv_place_stock')->where('place_id', $place->id)->delete();
            $main->update(['is_main' => false]);
            $place->update(['is_main' => true]);
        });
    }

    /** Only an empty place can go, and the main one only as the last. Its name stays in the history. */
    public function remove(Place $place): void
    {
        $this->book->db()->transaction(function () use ($place): void {
            if ($place->is_main && $this->all($place->workspace_id)->count() > 1) {
                throw ValidationException::withMessages(['place' => 'This is your main place. Make another one the main place first.']);
            }
            $full = $place->is_main ? 0 : $this->products($place)->count();
            if ($full > 0) {
                throw ValidationException::withMessages(['place' => $place->name.' still has '.$full.' '.Str::plural('product', $full).'. Move them to another place first.']);
            }
            Channel::query()->where('place_id', $place->id)->update(['place_id' => null]);
            Purchase::query()->where('place_id', $place->id)->whereIn('status', [Purchase::DRAFT, Purchase::ORDERED])->update(['place_id' => null]);
            $this->book->db()->table('inv_place_stock')->where('place_id', $place->id)->delete();
            $place->update(['is_main' => false, 'removed_at' => now()]);
        });
    }

    /** Products with pieces at this place (or owed by it), each with `here`. */
    public function products(Place $place): Builder
    {
        $here = $this->hereSql($place);

        return Item::query()->where('inv_items.workspace_id', $place->workspace_id)->where('inv_items.is_bundle', false)->whereRaw($here.' <> 0')->select('inv_items.*')->selectRaw($here.' as here');
    }

    /** @return array{products: int, pieces: int} */
    public function sums(Place $place): array
    {
        $here = $this->hereSql($place);
        $sums = Item::query()->where('inv_items.workspace_id', $place->workspace_id)->where('inv_items.is_bundle', false)->toBase()->selectRaw('count(case when '.$here.' <> 0 then 1 end) as products, coalesce(sum('.$here.'), 0) as pieces')->first();

        return ['products' => (int) $sums->products, 'pieces' => (int) $sums->pieces];
    }

    private function hereSql(Place $place): string
    {
        $other = 'coalesce((select sum(s.on_hand) from inv_place_stock s where s.item_id = inv_items.id'.($place->is_main ? '' : ' and s.place_id = '.$place->id).'), 0)';

        return $place->is_main ? '(inv_items.on_hand - '.$other.')' : $other;
    }

    /** @param Collection<int, Place> $others */
    private function free(Collection $others, string $name): void
    {
        if ($others->contains(static fn (Place $p): bool => mb_strtolower($p->name) === mb_strtolower(trim($name)))) {
            throw ValidationException::withMessages(['name' => 'You already have a place called "'.trim($name).'".']);
        }
    }
}

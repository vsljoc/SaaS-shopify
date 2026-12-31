<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Item;
use App\Models\Inventory\Purchase;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Bundles and packs: things for sale that are made of other products ("Mug and coaster", "Pack of 6"). They have no
 * stock of their own. Selling one takes its parts, so the parts, the bundle and every channel stay in step.
 *
 * Each order line remembers what the bundle was made of when it was sold (inv_line_parts): a changed recipe never
 * changes what an old order took or gives back.
 */
final class Bundles
{
    public const MOST_PARTS = 20;

    public const MOST_PIECES = 1000;

    public function __construct(private readonly StockBook $book) {}

    /** @param array<string, mixed> $data name, sku, …  @param array<int, int> $parts product id => pieces */
    public function make(string $workspaceId, array $data, array $parts): Item
    {
        return $this->book->db()->transaction(function () use ($workspaceId, $data, $parts): Item {
            $this->check($workspaceId, null, $parts);
            $item = $this->book->create($workspaceId, ['buffer' => 0, 'cost_minor' => null, 'is_bundle' => true] + $data, 0);
            $this->write($item, $parts);

            return $item;
        });
    }

    /**
     * Changes what it is made of. An ordinary product becomes a bundle: the number counted for it so far goes, with a
     * line in the history, because from now on it is worked out from the parts.
     *
     * @param  array<int, int>  $parts
     */
    public function change(Item $item, array $parts, ?int $userId = null): void
    {
        $this->book->db()->transaction(function () use ($item, $parts, $userId): void {
            $this->check($item->workspace_id, $item, $parts);
            if (! $item->is_bundle) {
                $this->book->setTo($item->id, 0, ['user_id' => $userId, 'note' => 'Is a bundle now: its stock comes from its parts']);
                $this->book->db()->table('inv_place_stock')->where('item_id', $item->id)->delete();
                $item->refresh()->update(['is_bundle' => true, 'buffer' => 0, 'cost_minor' => null]);
            }
            $this->write($item, $parts);
            // Older orders of it count for the parts too: when to order them again depends on it.
            $this->remember(static fn (Builder $lines) => $lines->where('l.item_id', $item->id));
            $this->book->touch($item->id);
        });
    }

    /** Has stock of its own again, counted from 0. Orders sold as a bundle still give back their parts. */
    public function dissolve(Item $item): void
    {
        $this->book->db()->transaction(function () use ($item): void {
            $this->book->db()->table('inv_item_parts')->where('bundle_id', $item->id)->delete();
            $item->update(['is_bundle' => false]);
            $this->book->touch($item->id);
        });
    }

    /** The bundles that need one of these products. @param list<int> $itemIds @return list<int> */
    public function using(array $itemIds): array
    {
        return $itemIds === [] ? [] : $this->book->db()->table('inv_item_parts')->whereIn('item_id', $itemIds)->distinct()->pluck('bundle_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Writes down what bundles are made of, for order lines that do not have it yet.
     *
     * @param  callable(Builder): mixed  $only  narrows down the lines (alias l)
     */
    public function remember(callable $only): void
    {
        $db = $this->book->db();
        $lines = $db->table('inv_order_lines as l')->join('inv_item_parts as p', 'p.bundle_id', '=', 'l.item_id')->join('inv_items as i', 'i.id', '=', 'p.item_id')
            ->whereNotExists(static fn (Builder $q) => $q->from('inv_line_parts as known')->whereColumn('known.order_line_id', 'l.id')->selectRaw('1'))
            ->select(['l.id', 'p.item_id', 'p.pieces', 'i.cost_minor']);
        $only($lines);
        $db->table('inv_line_parts')->insertUsing(['order_line_id', 'item_id', 'pieces', 'unit_cost_minor'], $lines);
    }

    /** What this line, or one bundle without a line, takes off the stock: product id => pieces. [] for an ordinary product. @return array<int, int> */
    public function taken(?int $lineId, int $itemId): array
    {
        $db = $this->book->db();
        $line = static fn (): array => $lineId === null ? [] : $db->table('inv_line_parts')->where('order_line_id', $lineId)->orderBy('item_id')->pluck('pieces', 'item_id')->all();
        $parts = $line();
        if ($parts === [] && $db->table('inv_items')->where('id', $itemId)->value('is_bundle')) {
            if ($lineId !== null) {
                $this->remember(static fn (Builder $q) => $q->where('l.id', $lineId));
            }
            $parts = $line() ?: $db->table('inv_item_parts')->where('bundle_id', $itemId)->orderBy('item_id')->pluck('pieces', 'item_id')->all();
        }

        return array_map('intval', $parts);
    }

    // -------------------------------------------------------------------------------------------

    /** @param array<int, int> $parts */
    private function check(string $workspaceId, ?Item $item, array $parts): void
    {
        $say = static fn (string $text) => throw ValidationException::withMessages(['lines' => $text]);
        if ($parts === [] || (count($parts) === 1 && reset($parts) < 2)) {
            $say('A bundle needs two products, or two pieces of one.');
        }
        $known = Item::query()->where('workspace_id', $workspaceId)->whereNull('archived_at')->where('is_bundle', false)->when($item, static fn ($q) => $q->whereKeyNot($item->id))->whereKey(array_keys($parts))->count();
        if ($known !== count($parts)) {
            $say('A bundle is made of products that have stock of their own, not of other bundles or of itself.');
        }
        if ($item && ! $item->is_bundle && $this->using([$item->id]) !== []) {
            $say($item->name.' is part of another bundle, so it needs stock of its own.');
        }
        if ($item && ! $item->is_bundle && $this->book->db()->table('inv_purchase_lines as l')->join('inv_purchases as p', 'p.id', '=', 'l.purchase_id')->where('l.item_id', $item->id)->whereIn('p.status', [Purchase::DRAFT, Purchase::ORDERED])->exists()) {
            $say($item->name.' is on a purchase order that is not finished yet. Finish that first.');
        }
    }

    /** @param array<int, int> $parts */
    private function write(Item $item, array $parts): void
    {
        $db = $this->book->db();
        $db->table('inv_item_parts')->where('bundle_id', $item->id)->delete();
        $db->table('inv_item_parts')->insert(array_map(static fn (int $id, int $pieces): array => ['bundle_id' => $item->id, 'item_id' => $id, 'pieces' => $pieces], array_keys($parts), $parts));
        $item->unsetRelation('parts');
    }
}

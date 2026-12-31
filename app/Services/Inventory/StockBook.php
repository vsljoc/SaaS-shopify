<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Place;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The shared stock. The only place that changes inv_items.on_hand: always together with a line in the history.
 * It also remembers which products changed, so ChannelSync::announce() can bring their channels in step.
 *
 * Places (warehouses): on_hand is all pieces together, and inv_place_stock has those that are not at the main place.
 * So the main place always has the rest, the parts add up by themselves, and a change without a place still lands
 * somewhere. A seller without places notices none of this.
 */
final class StockBook
{
    /** @var array<int, true> */
    private array $touched = [];

    public function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /**
     * Adds ($quantity > 0) or takes away pieces. With place_id all of them at that place; without it they come from
     * where the channel ships and then from where there are some, and a cancelled order goes back to where it came from.
     *
     * @param  array{channel_id?: ?int, order_id?: ?int, unit_price_minor?: ?int, unit_cost_minor?: ?int, note?: ?string, user_id?: ?int, happened_at?: ?CarbonInterface, place_id?: ?int, purchase_id?: ?int}  $details
     */
    public function move(int $itemId, string $kind, int $quantity, array $details = []): Item
    {
        return $this->db()->transaction(function () use ($itemId, $kind, $quantity, $details): Item {
            $item = $this->lock($itemId);
            foreach ($this->spread($item, $quantity, $details) as [$place, $pieces]) {
                $this->write($item, $kind, $pieces, ['place_id' => $place] + $details);
            }

            return $item;
        });
    }

    /** Sets the number after counting, of one place or of all together. No line is written when it was already right. */
    public function setTo(int $itemId, int $onHand, array $details = []): Item
    {
        return $this->db()->transaction(function () use ($itemId, $onHand, $details): Item {
            $item = $this->lock($itemId);
            $by = $onHand - (isset($details['place_id']) ? $this->stockAt($item)[$details['place_id']] ?? 0 : $item->on_hand);

            return $by === 0 ? $item : $this->move($itemId, Movement::COUNT, $by, $details);
        });
    }

    /** Carries pieces from one place to another. No channel is told: what can be sold stays the same. */
    public function carry(int $itemId, int $from, int $to, int $pieces, array $details = []): Item
    {
        return $this->db()->transaction(function () use ($itemId, $from, $to, $pieces, $details): Item {
            $item = $this->lock($itemId);
            $there = $this->stockAt($item);
            if ($from === $to || ! isset($there[$from], $there[$to]) || $pieces < 1) {
                throw ValidationException::withMessages(['to' => 'Choose two different places.']);
            }
            if ($there[$from] < $pieces) {
                throw ValidationException::withMessages(['pieces' => 'There '.($there[$from] === 1 ? 'is' : 'are').' only '.number_format(max(0, $there[$from])).' of '.$item->name.' at that place.']);
            }
            $this->store($item, $from, -$pieces);
            $this->store($item, $to, $pieces);
            $this->note($item, Movement::MOVED, 0, ['place_id' => $from, 'to_place_id' => $to, 'moved' => $pieces] + $details);

            return $item;
        });
    }

    /** Pieces at each place of this seller, the main one first; [] without places. @return array<int, int> place id => pieces */
    public function stockAt(Item $item): array
    {
        $places = Place::query()->live()->where('workspace_id', $item->workspace_id)->inOrder()->pluck('is_main', 'id')->all();
        if ($places === []) {
            return [];
        }
        $other = $this->db()->table('inv_place_stock')->where('item_id', $item->id)->pluck('on_hand', 'place_id')->all();
        $there = [];
        foreach ($places as $id => $main) {
            $there[$id] = $main ? $item->on_hand - (int) array_sum($other) : (int) ($other[$id] ?? 0);
        }

        return $there;
    }

    /** @param array{sku?: ?string, name: string, cost_minor?: ?int, price_minor?: ?int, currency?: string, buffer?: int, low_at?: int} $data */
    public function create(string $workspaceId, array $data, int $onHand, array $details = []): Item
    {
        return $this->db()->transaction(function () use ($workspaceId, $data, $onHand, $details): Item {
            $data['name'] = mb_substr(trim($data['name']) ?: 'Product', 0, 255);
            $data['sku'] = $this->freeSku($workspaceId, trim((string) ($data['sku'] ?? '')) ?: Str::upper(Str::slug(mb_substr($data['name'], 0, 40))));
            $item = Item::create(['workspace_id' => $workspaceId] + $data);
            if ($item->is_bundle) {
                $this->touch($item->id);   // it starts with no number of its own

                return $item->refresh();
            }
            [[$place]] = $this->spread($item, max(0, $onHand), $details);

            return $this->write($item, Movement::OPENING, $onHand, ['place_id' => $place] + $details);
        });
    }

    /** The product with this SKU, capitals or not. */
    public function bySku(string $workspaceId, string $sku): ?Item
    {
        $sku = mb_strtolower(trim($sku));

        return $sku === '' ? null : Item::query()->where('workspace_id', $workspaceId)->whereRaw('lower(sku) = ?', [$sku])
            ->orderByRaw('case when archived_at is null then 0 else 1 end')->orderBy('id')->first();
    }

    /** Something other than the number changed what channels may sell: the buffer, or archived. */
    public function touch(int $itemId): void
    {
        $this->touched[$itemId] = true;
    }

    /** @return list<int> products changed since the last call */
    public function takeTouched(): array
    {
        $ids = array_keys($this->touched);
        $this->touched = [];

        return $ids;
    }

    private function lock(int $itemId): Item
    {
        $item = Item::query()->whereKey($itemId)->lockForUpdate()->firstOrFail();
        if ($item->is_bundle) {
            throw new LogicException('A bundle has no stock of its own: move its parts.');
        }

        return $item;
    }

    /**
     * Which places a change belongs to. Asked after the product is locked, so it is the state of this moment.
     *
     * @return non-empty-list<array{0: ?int, 1: int}> place and pieces; the place is null for a seller without places
     */
    private function spread(Item $item, int $quantity, array $details): array
    {
        $there = $this->stockAt($item);
        if ($there === []) {
            return [[null, $quantity]];
        }
        if (isset($details['place_id'], $there[$details['place_id']])) {
            return [[(int) $details['place_id'], $quantity]];
        }
        $home = isset($details['channel_id']) ? (int) Channel::query()->whereKey($details['channel_id'])->value('place_id') : 0;
        $home = isset($there[$home]) ? $home : array_key_first($there);
        if ($quantity >= 0) {
            // Back to where this order took them.
            $from = isset($details['order_id']) ? $this->db()->table('inv_movements')->where('order_id', $details['order_id'])->where('item_id', $item->id)->whereIn('place_id', array_keys($there))
                ->groupBy('place_id')->havingRaw('sum(quantity) < 0')->orderBy('place_id')->selectRaw('place_id, -sum(quantity) as pieces')->pluck('pieces', 'place_id')->all() : [];
        } else {
            arsort($there);
            $from = array_filter([$home => $there[$home]] + $there, static fn (int $pieces): bool => $pieces > 0);
        }
        $parts = [];
        $left = abs($quantity);
        foreach ($from as $place => $pieces) {
            if ($left > 0) {
                $parts[$place] = min($left, (int) $pieces);
                $left -= $parts[$place];
            }
        }
        // Sold more than there is anywhere: the place it ships from owes them.
        if ($left > 0 || $parts === []) {
            $parts[$home] = ($parts[$home] ?? 0) + $left;
        }

        return array_map(static fn (int $place, int $pieces): array => [$place, $quantity < 0 ? -$pieces : $pieces], array_keys($parts), $parts);
    }

    /** Only places other than the main one have a row. The product is locked, so nobody else writes it. */
    private function store(Item $item, int $placeId, int $pieces): void
    {
        if ($pieces === 0 || Place::query()->whereKey($placeId)->value('is_main')) {
            return;
        }
        $row = fn () => $this->db()->table('inv_place_stock')->where('item_id', $item->id)->where('place_id', $placeId);
        $row()->exists() ? $row()->increment('on_hand', $pieces) : $this->db()->table('inv_place_stock')->insert(['item_id' => $item->id, 'place_id' => $placeId, 'on_hand' => $pieces]);
    }

    private function write(Item $item, string $kind, int $quantity, array $details): Item
    {
        $item->on_hand += $quantity;
        // Enough again: the next time it runs low is news (LowStock).
        $item->low_told = $item->available() > $item->low_at ? null : $item->low_told;
        $item->save();
        isset($details['place_id']) ? $this->store($item, (int) $details['place_id'], $quantity) : null;
        $this->note($item, $kind, $quantity, $details);
        $this->touch($item->id);

        return $item;
    }

    private function note(Item $item, string $kind, int $quantity, array $details): void
    {
        Movement::create([
            'workspace_id' => $item->workspace_id, 'item_id' => $item->id, 'channel_id' => $details['channel_id'] ?? null, 'kind' => $kind,
            'quantity' => $quantity, 'balance' => $item->on_hand, 'unit_price_minor' => $details['unit_price_minor'] ?? null,
            'unit_cost_minor' => $details['unit_cost_minor'] ?? $item->cost_minor, 'currency' => $item->currency, 'order_id' => $details['order_id'] ?? null,
            'place_id' => $details['place_id'] ?? null, 'to_place_id' => $details['to_place_id'] ?? null, 'moved' => $details['moved'] ?? null, 'purchase_id' => $details['purchase_id'] ?? null,
            'note' => isset($details['note']) ? mb_substr($details['note'], 0, 300) : null, 'user_id' => $details['user_id'] ?? null,
            'happened_at' => $details['happened_at'] ?? now(), 'created_at' => now(),
        ]);
    }

    private function freeSku(string $workspaceId, string $wanted): string
    {
        $wanted = mb_substr($wanted === '' ? 'PRODUCT' : $wanted, 0, 90);
        $taken = Item::query()->where('workspace_id', $workspaceId)->where('sku', 'like', addcslashes($wanted, '\\%_').'%')->pluck('sku')
            ->map(static fn (string $sku): string => mb_strtolower($sku))->flip();
        for ($sku = $wanted, $i = 2; $taken->has(mb_strtolower($sku)); $i++) {
            $sku = $wanted.'-'.$i;
        }

        return $sku;
    }
}

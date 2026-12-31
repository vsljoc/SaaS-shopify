<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The shared stock. The only place that changes inv_items.on_hand: always together with a line in the history.
 * It also remembers which products changed, so ChannelSync::announce() can bring their channels in step.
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
     * Adds ($quantity > 0) or takes away pieces.
     *
     * @param  array{channel_id?: ?int, order_id?: ?int, unit_price_minor?: ?int, note?: ?string, user_id?: ?int, happened_at?: ?CarbonInterface}  $details
     */
    public function move(int $itemId, string $kind, int $quantity, array $details = []): Item
    {
        return $this->db()->transaction(fn (): Item => $this->write($this->lock($itemId), $kind, $quantity, $details));
    }

    /** Sets the number after counting. No line is written when it was already right. */
    public function setTo(int $itemId, int $onHand, array $details = []): Item
    {
        return $this->db()->transaction(function () use ($itemId, $onHand, $details): Item {
            $item = $this->lock($itemId);

            return $item->on_hand === $onHand ? $item : $this->write($item, Movement::COUNT, $onHand - $item->on_hand, $details);
        });
    }

    /** @param array{sku?: ?string, name: string, cost_minor?: ?int, price_minor?: ?int, currency?: string, buffer?: int, low_at?: int} $data */
    public function create(string $workspaceId, array $data, int $onHand, array $details = []): Item
    {
        return $this->db()->transaction(function () use ($workspaceId, $data, $onHand, $details): Item {
            $data['name'] = mb_substr(trim($data['name']) ?: 'Product', 0, 255);
            $data['sku'] = $this->freeSku($workspaceId, trim((string) ($data['sku'] ?? '')) ?: Str::upper(Str::slug(mb_substr($data['name'], 0, 40))));
            $item = Item::create(['workspace_id' => $workspaceId] + $data);

            return $this->write($item, Movement::OPENING, $onHand, $details);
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
        return Item::query()->whereKey($itemId)->lockForUpdate()->firstOrFail();
    }

    private function write(Item $item, string $kind, int $quantity, array $details): Item
    {
        $item->on_hand += $quantity;
        $item->save();
        Movement::create([
            'workspace_id' => $item->workspace_id, 'item_id' => $item->id, 'channel_id' => $details['channel_id'] ?? null, 'kind' => $kind,
            'quantity' => $quantity, 'balance' => $item->on_hand, 'unit_price_minor' => $details['unit_price_minor'] ?? null,
            'unit_cost_minor' => $item->cost_minor, 'currency' => $item->currency, 'order_id' => $details['order_id'] ?? null,
            'note' => isset($details['note']) ? mb_substr($details['note'], 0, 300) : null, 'user_id' => $details['user_id'] ?? null,
            'happened_at' => $details['happened_at'] ?? now(), 'created_at' => now(),
        ]);
        $this->touch($item->id);

        return $item;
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

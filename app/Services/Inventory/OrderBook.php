<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Models\Inventory\OrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Orders of every channel, and what they take off the shared stock. An order can be recorded any number of
 * times: each line remembers how many pieces it has taken (`taken`), so only the difference moves the stock.
 * A line of a bundle takes the parts of the bundle instead (Bundles).
 */
final class OrderBook
{
    public function __construct(private readonly StockBook $book, private readonly Bundles $bundles) {}

    // ---- Marketplaces and files ---------------------------------------------------------------

    /**
     * @param  array{id: string, number: string, status: string, ordered_at: CarbonImmutable, currency: string, lines: list<array{id: string,
     *     listings?: list<string>, sku: string, title: string, quantity: int, cancelled?: int, lost?: int, price_minor: int, status?: string}>}  $o
     *     lost: pieces of a cancelled order that did not go back into stock
     * @return array{new: bool, unknown: list<string>} unknown: SKUs of lines that belong to no product yet
     */
    public function record(Channel $channel, array $o): array
    {
        return $this->book->db()->transaction(function () use ($channel, $o): array {
            $order = Order::query()->where(['channel_id' => $channel->id, 'external_id' => mb_substr($o['id'], 0, 191)])->lockForUpdate()->first();
            $new = $order === null;
            $order ??= Order::create([
                'workspace_id' => $channel->workspace_id, 'channel_id' => $channel->id, 'external_id' => mb_substr($o['id'], 0, 191),
                'number' => mb_substr($o['number'], 0, 100), 'status' => $o['status'], 'currency' => $o['currency'] ?: 'INR', 'ordered_at' => $o['ordered_at'],
                'counted' => $channel->counting_from === null || $o['ordered_at']->greaterThanOrEqualTo($channel->counting_from),
            ]);
            // The first look at a marketplace brings old orders; those are no news.
            if ($new && $o['status'] === Order::OPEN && $o['ordered_at']->greaterThan(now()->subDay())) {
                \App\Services\Push\Alerts::account($channel->workspace_id, 'orders', 'New order on '.$channel->name, $order->number.': '.implode(', ', array_slice(array_map(static fn (array $l): string => $l['quantity'].' × '.$l['title'], $o['lines']), 0, 3)),
                    \App\Services\Push\Alerts::path('inventory.channels.show', $channel->id), 'market-'.$order->id);
            }
            $lines = $order->lines()->get()->keyBy('external_id');
            // Lines this answer does not mention keep the state they had.
            $states = $lines->map(static fn (OrderLine $l): string => $l->cancelled >= $l->quantity ? Order::CANCELLED : $order->status)->all();
            $unknown = [];
            foreach ($o['lines'] as $l) {
                $line = $lines->get(mb_substr($l['id'], 0, 191)) ?? new OrderLine(['order_id' => $order->id, 'workspace_id' => $order->workspace_id, 'external_id' => mb_substr($l['id'], 0, 191)]);
                $status = $l['status'] ?? $o['status'];
                $line->fill([
                    'sku' => mb_substr($l['sku'], 0, 191), 'title' => mb_substr($l['title'], 0, 255), 'quantity' => $l['quantity'], 'unit_price_minor' => max(0, $l['price_minor']),
                    'cancelled' => $status === Order::CANCELLED ? max(0, $l['quantity'] - ($l['lost'] ?? 0)) : min($l['quantity'], $l['cancelled'] ?? 0),
                ]);
                if ($line->item_id === null) {
                    [$line->listing_id, $line->item_id] = $this->resolve($channel, $l);
                    if ($line->item_id === null) {
                        $unknown[] = $l['sku'];
                    }
                }
                $linked = $line->item_id !== null && $line->isDirty('item_id');
                $line->save();
                $linked ? $this->remember($line) : null;
                $lines->put($line->external_id, $line);
                $states[$line->external_id] = $status;
                $this->settle($channel, $order, $line, $status);
            }
            $order->update(['status' => $this->statusOf(array_values($states), $o['status']),
                'total_minor' => $lines->sum(static fn (OrderLine $l): int => $l->quantity * $l->unit_price_minor)]);

            return ['new' => $new, 'unknown' => array_values(array_unique($unknown))];
        });
    }

    /**
     * A listing was linked to a product: its sales so far belong to that product now. Sales the marketplace had
     * already taken off its own number ($includedUntil) are only noted, not taken off again.
     */
    public function adopt(Channel $channel, Listing $listing, ?CarbonImmutable $includedUntil = null): void
    {
        $lines = OrderLine::query()->whereNull('item_id')->whereHas('order', fn ($q) => $q->where('channel_id', $channel->id))
            ->where(fn ($q) => $q->where('listing_id', $listing->id)->when($listing->sku !== '', fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('listing_id')->where('sku', $listing->sku))))
            ->with('order')->orderBy('id')->get();
        foreach ($lines as $line) {
            $this->book->db()->transaction(function () use ($channel, $listing, $line, $includedUntil): void {
                $order = $line->order;
                $line->fill(['listing_id' => $listing->id, 'item_id' => $listing->item_id]);
                if ($includedUntil !== null && $order->ordered_at->lessThanOrEqualTo($includedUntil)) {
                    $line->taken = $order->counted ? $this->wanted($line, $order->status) : 0;
                }
                $line->save();
                $this->remember($line);
                $this->settle($channel, $order, $line, $order->status);
            });
        }
    }

    // ---- Own stores ---------------------------------------------------------------------------

    /** A sale at a store of ours, from one row of its stock_changes. Runs inside the caller's transaction. */
    public function storeSale(Channel $channel, Listing $listing, object $row): void
    {
        $pieces = -(int) $row->quantity;
        $order = $line = null;
        if ($row->order_id !== null) {
            $order = Order::query()->firstOrCreate(['channel_id' => $channel->id, 'external_id' => (string) $row->order_id], [
                'workspace_id' => $channel->workspace_id, 'number' => (string) $row->order_number, 'status' => Order::OPEN, 'ordered_at' => $row->created_at,
            ]);
            $line = OrderLine::query()->firstOrNew(['order_id' => $order->id, 'external_id' => (string) $row->variant_id],
                ['workspace_id' => $channel->workspace_id, 'item_id' => $listing->item_id, 'listing_id' => $listing->id, 'sku' => $listing->sku, 'title' => $listing->title, 'quantity' => 0]);
            // Not linked to a product: nothing is taken now, but it is as soon as the owner links it (adopt).
            $line->fill(['quantity' => $line->quantity + $pieces, 'taken' => $line->taken + ($listing->item_id !== null ? $pieces : 0), 'unit_price_minor' => (int) $row->unit_price_minor])->save();
            $line->item_id !== null ? $this->remember($line) : null;
            $order->increment('total_minor', $pieces * (int) $row->unit_price_minor);
        }
        if ($listing->item_id !== null) {
            $this->move($line, $listing->item_id, Movement::SALE, -$pieces, ['channel_id' => $channel->id, 'order_id' => $order?->id,
                'unit_price_minor' => $row->unit_price_minor, 'happened_at' => CarbonImmutable::parse($row->created_at)]);
        }
    }

    /** A cancelled order at a store of ours. Orders from before the connection are not known, but their pieces did come back. */
    public function storeCancel(Channel $channel, Listing $listing, object $row): void
    {
        $pieces = (int) $row->quantity;
        $order = $row->order_id === null ? null : Order::query()->where(['channel_id' => $channel->id, 'external_id' => (string) $row->order_id])->first();
        $line = $order?->lines()->where('external_id', (string) $row->variant_id)->first();
        if ($line) {
            $line->update(['cancelled' => min($line->quantity, $line->cancelled + $pieces), 'taken' => max(0, $line->taken - $pieces)]);
            if (! $order->lines()->whereColumn('cancelled', '<', 'quantity')->exists()) {
                $order->update(['status' => Order::CANCELLED]);
            }
        }
        if ($listing->item_id !== null) {
            $this->move($line, $listing->item_id, Movement::CANCELLED, $pieces, ['channel_id' => $channel->id, 'order_id' => $order?->id, 'happened_at' => CarbonImmutable::parse($row->created_at)]);
        }
    }

    // -------------------------------------------------------------------------------------------

    /** @return array{0: ?int, 1: ?int} listing and product of a line */
    private function resolve(Channel $channel, array $l): array
    {
        $listings = Listing::query()->where('channel_id', $channel->id);
        $listing = null;
        foreach ($l['listings'] ?? [] as $id) {
            $listing ??= (clone $listings)->where('external_id', $id)->first();
        }
        if (! $listing && $l['sku'] !== '') {
            $listing = $listings->whereRaw('lower(sku) = ?', [mb_strtolower($l['sku'])])->orderByRaw('case when item_id is null then 1 else 0 end')->orderBy('id')->first();
        }
        if ($listing) {
            return [$listing->id, $listing->item_id];
        }
        if (! $channel->isByFile() || $l['sku'] === '') {
            return [null, null];
        }
        // A marketplace that works by file has no list of its own: it grows with the files.
        $item = $this->book->bySku($channel->workspace_id, $l['sku']);
        $listing = Listing::create(['workspace_id' => $channel->workspace_id, 'channel_id' => $channel->id, 'item_id' => $item?->id,
            'external_id' => mb_substr($l['sku'], 0, 191), 'sku' => mb_substr($l['sku'], 0, 191), 'title' => mb_substr($l['title'], 0, 255)]);

        return [$listing->id, $listing->item_id];
    }

    private function settle(Channel $channel, Order $order, OrderLine $line, string $status): void
    {
        if (! $order->counted || $line->item_id === null || ! Item::query()->whereKey($line->item_id)->exists()) {
            return;
        }
        $take = $this->wanted($line, $status) - $line->taken;
        if ($take === 0) {
            return;
        }
        $line->update(['taken' => $line->taken + $take]);
        $this->move($line, $line->item_id, $take > 0 ? Movement::SALE : Movement::CANCELLED, -$take, [
            'channel_id' => $channel->id, 'order_id' => $order->id, 'unit_price_minor' => $line->unit_price_minor, 'happened_at' => $take > 0 ? $order->ordered_at : now(),
        ]);
        // The marketplace changed its own number too, so the last one we sent says nothing any more: send it again,
        // also when a delivery meanwhile brought our stock back to that same number.
        if ($line->listing_id !== null && ! $channel->isSite() && ! $channel->isByFile()) {
            $listing = Listing::query()->find($line->listing_id);
            $known = collect([$listing?->sent_at, $channel->listings_read_at])->filter()->max();
            $listing?->update(['shown' => max(0, $listing->lastShown() - ($known === null || $order->ordered_at->greaterThan($known) ? $take : 0)), 'quantity' => null]);
        }
    }

    /** Moves the product of a line, or the parts it is a bundle of. */
    private function move(?OrderLine $line, int $itemId, string $kind, int $quantity, array $details): void
    {
        $parts = $this->bundles->taken($line?->id, $itemId);
        if ($parts === []) {
            $this->book->move($itemId, $kind, $quantity, $details);
        }
        foreach ($parts as $id => $pieces) {
            // The price belongs to the bundle, not to one of its parts.
            $this->book->move($id, $kind, $quantity * $pieces, ['unit_price_minor' => null] + $details);
        }
    }

    private function remember(OrderLine $line): void
    {
        $this->bundles->remember(static fn (Builder $lines) => $lines->where('l.id', $line->id));
    }

    /** How many pieces the line should have taken. A return gives none back: the seller checks the pieces first. */
    private function wanted(OrderLine $line, string $status): int
    {
        return $status === Order::WAITING ? 0 : $line->quantity - $line->cancelled;
    }

    /** One word for an order whose lines may differ. @param list<string> $states */
    private function statusOf(array $states, string $fallback): string
    {
        foreach ([Order::OPEN, Order::SHIPPED, Order::RETURNED, Order::WAITING, Order::CANCELLED] as $status) {
            if (in_array($status, $states, true)) {
                return $status;
            }
        }

        return $fallback;
    }
}

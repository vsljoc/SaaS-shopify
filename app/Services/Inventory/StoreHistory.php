<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use App\Models\Inventory\OrderLine;
use App\Models\Tenant;
use App\Models\Tenant\Order as StoreOrder;
use App\Repositories\StockChangeRepository;
use App\Support\TenantScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the reports need from an own store and SiteStock does not bring: the orders placed before it was connected,
 * and whether an order was shipped or sent back. Nothing here changes the stock.
 */
final class StoreHistory
{
    /** Twelve months to look at, and twelve to compare them with. */
    private const MONTHS = 24;

    private const CHUNK = 300;

    private const STATUS = [
        StoreOrder::STATUS_SHIPPED => Order::SHIPPED, StoreOrder::STATUS_OUT_FOR_DELIVERY => Order::SHIPPED, StoreOrder::STATUS_DELIVERED => Order::SHIPPED,
        StoreOrder::STATUS_RETURNED => Order::RETURNED, StoreOrder::STATUS_CANCELLED => Order::CANCELLED,
    ];

    public function __construct(private readonly StockBook $book, private readonly StockChangeRepository $changes, private readonly Bundles $bundles) {}

    /** True when everything is done, false when the time was up. Call it after SiteStock::run(). */
    public function run(Channel $channel, Tenant $site, float $until): bool
    {
        $done = $channel->setting('history') === true;
        while (! $done) {
            $after = $this->past($channel, $site, (int) $channel->setting('history', 0));
            $channel->fill(['settings' => ['history' => $after ?? true] + ($channel->settings ?? [])])->save();
            if ($after === null) {
                break;
            }
            if (microtime(true) >= $until) {
                return false;
            }
        }
        $this->states($channel, $site, $done ? $channel->synced_at?->subMinutes(10) : null);

        return true;
    }

    /** Look at the orders of this store once more, for example after a pause. Known ones are left out. */
    public static function forget(Channel $channel): void
    {
        $channel->settings = Arr::except($channel->settings ?? [], 'history');
    }

    /** One part of the older orders. Returns the last id read, or null when there are no more. */
    private function past(Channel $channel, Tenant $site, int $after): ?int
    {
        [$orders, $lines, $coming] = TenantScope::run($site, function () use ($after): array {
            $db = DB::connection('tenant');
            $orders = $db->table('orders')->where('id', '>', $after)->where('created_at', '>=', now()->subMonths(self::MONTHS))->orderBy('id')->limit(self::CHUNK)
                ->get(['id', 'order_number', 'status', 'currency', 'created_at']);

            // Sales the shared stock has not taken over yet come by themselves (SiteStock).
            return [$orders, $db->table('order_items')->whereIn('order_id', $orders->pluck('id'))->orderBy('id')->get(['id', 'order_id', 'variant_id', 'sku', 'product_name', 'variant_title', 'quantity', 'unit_price_minor'])->groupBy('order_id'),
                $this->changes->ordersWaiting($orders->pluck('id')->all())];
        });
        if ($orders->isEmpty()) {
            return null;
        }
        $known = $this->ordersOf($channel)->whereIn('external_id', $orders->pluck('id')->map(static fn (mixed $id): string => (string) $id))->pluck('external_id')->flip();
        $new = $orders->reject(static fn (object $o): bool => $known->has((string) $o->id) || isset($coming[(int) $o->id]) || ! $lines->has($o->id));
        $listings = Listing::query()->where('channel_id', $channel->id)->whereIn('external_id', $new->flatMap(static fn (object $o): Collection => $lines[$o->id]->pluck('variant_id'))->filter()->unique()->map(static fn (mixed $id): string => (string) $id)->values())
            ->get(['id', 'external_id', 'item_id'])->keyBy('external_id');
        $this->book->db()->transaction(function () use ($channel, $new, $lines, $listings): void {
            $rows = [];
            foreach ($new as $o) {
                $status = self::STATUS[$o->status] ?? Order::OPEN;
                $order = Order::create(['workspace_id' => $channel->workspace_id, 'channel_id' => $channel->id, 'external_id' => (string) $o->id, 'number' => (string) $o->order_number, 'status' => $status,
                    'currency' => $o->currency ?: 'INR', 'counted' => false, 'ordered_at' => CarbonImmutable::parse($o->created_at), 'total_minor' => $lines[$o->id]->sum(static fn (object $l): int => $l->quantity * $l->unit_price_minor)]);
                $seen = [];
                foreach ($lines[$o->id] as $l) {
                    $listing = $l->variant_id === null ? null : $listings->get((string) $l->variant_id);
                    // The variant names the line, as in OrderBook::storeSale. Deleted ones, and one that is there twice, need another name.
                    $name = $l->variant_id === null || isset($seen[$l->variant_id]) ? 'line-'.$l->id : (string) $l->variant_id;
                    $seen[(string) $l->variant_id] = true;
                    $rows[] = ['order_id' => $order->id, 'workspace_id' => $channel->workspace_id, 'item_id' => $listing?->item_id, 'listing_id' => $listing?->id, 'external_id' => $name,
                        'sku' => (string) $l->sku, 'title' => mb_substr($l->product_name.($l->variant_title === '' ? '' : ' · '.$l->variant_title), 0, 255), 'quantity' => $l->quantity,
                        'cancelled' => $status === Order::CANCELLED ? $l->quantity : 0, 'unit_price_minor' => $l->unit_price_minor, 'taken' => 0, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                OrderLine::query()->insert($chunk);
                $this->bundles->remember(static fn ($lines) => $lines->whereIn('l.order_id', array_unique(array_column($chunk, 'order_id'))));
            }
        });

        return $orders->count() < self::CHUNK ? null : (int) $orders->last()->id;
    }

    /** Orders shipped, cancelled or sent back since then. A return stops being a sale; its pieces are put back by the seller. */
    private function states(Channel $channel, Tenant $site, ?CarbonInterface $since): void
    {
        $changed = TenantScope::run($site, fn (): Collection => DB::connection('tenant')->table('orders')->whereIn('status', array_keys(self::STATUS))
            ->where('updated_at', '>=', $since ?? now()->subMonths(self::MONTHS))->pluck('status', 'id'));
        foreach ($changed->groupBy(static fn (string $status): string => self::STATUS[$status], true) as $status => $orders) {
            foreach ($orders->keys()->map(static fn (mixed $id): string => (string) $id)->chunk(500) as $ids) {
                $mine = $this->ordersOf($channel)->whereIn('external_id', $ids->values())->whereIn('status', [Order::OPEN, Order::SHIPPED])->where('status', '<>', $status);
                if ($status === Order::CANCELLED) {
                    OrderLine::query()->whereIn('order_id', (clone $mine)->select('id'))->update(['cancelled' => DB::raw('quantity')]);
                }
                $mine->update(['status' => $status]);
            }
        }
    }

    /** Orders of this store, also from an earlier connection of it: those stay where they are and are not read twice. */
    private function ordersOf(Channel $channel): Builder
    {
        return Order::query()->whereIn('channel_id', Channel::query()->where('workspace_id', $channel->workspace_id)->where('tenant_id', $channel->tenant_id)->select('id'));
    }
}

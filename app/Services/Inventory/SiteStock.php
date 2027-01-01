<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Repositories\StockChangeRepository;
use App\Repositories\VariantStockRepository;
use App\Support\SiteMembers;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;

/**
 * Keeps an own store and the shared stock in step (INVENTORY_PLAN.md, "Own stores").
 *
 * For every linked variant this holds:  stock in the store = listing.quantity + changes not taken over yet.
 * Taking a change over moves listing.quantity (and the shared stock); a correction of ours is a change too.
 * So nothing is lost or counted twice, whatever happens between the two databases.
 */
final class SiteStock
{
    private const CHUNK = 500;

    public function __construct(
        private readonly StockBook $book,
        private readonly OrderBook $orders,
        private readonly VariantStockRepository $stock,
        private readonly StockChangeRepository $changes,
    ) {}

    /** The store of this channel, while it is live and somebody still manages both it and this inventory. */
    public function site(Channel $channel): ?Tenant
    {
        $site = $channel->tenant_id === null ? null : Tenant::query()->where('status', 'active')->where('site_type', 'ecommerce')->find($channel->tenant_id);
        if (! $site || $site->workspace_id === $channel->workspace_id) {
            return $site;
        }
        $managers = $this->book->db()->table('workspace_memberships')->where('workspace_id', $channel->workspace_id)->whereIn('role', ['owner', 'admin']);

        return $managers->whereIn('user_id', SiteMembers::of($site)->whereIn('role', SiteMembers::MANAGERS)->select('user_id'))->exists() ? $site : null;
    }

    /** Everything that is new in the store, then everything the store should show. */
    public function run(Channel $channel, Tenant $site): void
    {
        $this->absorb($channel, $site);
        $this->push($channel, $site);
        $this->absorb($channel, $site);
    }

    /**
     * Reads the products of the store. $fresh: the numbers as they are now replace what we knew (before
     * starting). Otherwise only variants without a listing are added.
     *
     * @param  list<int>|null  $only
     */
    public function import(Channel $channel, Tenant $site, bool $fresh = false, ?array $only = null): void
    {
        $known = $fresh ? collect() : $channel->listings()->live()->pluck('external_id')->flip();
        $seen = [];
        $after = 0;
        do {
            [$ids, $rows] = TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(function () use ($after, $only, $known): array {
                $ids = SiteProductVariant::query()->join('site_products as p', 'p.id', '=', 'site_product_variants.product_id')->where('p.sample', false)
                    ->where('site_product_variants.id', '>', $after)->when($only !== null, fn ($q) => $q->whereIn('site_product_variants.id', $only))
                    ->orderBy('site_product_variants.id')->limit(self::CHUNK)->pluck('site_product_variants.id')->map(static fn ($id): int => (int) $id)->all();
                $new = array_values(array_filter($ids, static fn (int $id): bool => ! $known->has((string) $id)));
                // Locked, so no sale is half done: the stock below includes every change written so far.
                $variants = $this->stock->lockVariants($new);
                $products = SiteProduct::query()->whereKey($variants->pluck('product_id')->unique()->all())->get()->keyBy('id');
                $last = $this->changes->lastSync($new);
                $this->changes->markVariantsTaken($new);

                return [$ids, $variants->map(static fn (SiteProductVariant $v): array => [
                    'id' => (int) $v->id, 'sku' => (string) $v->sku, 'stock' => (int) $v->stock_quantity, 'last' => $last[$v->id] ?? 0, 'product_id' => (int) $v->product_id,
                    'price' => $v->effectivePriceMinor($products[$v->product_id]), 'currency' => (string) $products[$v->product_id]->currency,
                    'title' => $products[$v->product_id]->name.($v->isDefault() ? '' : ' · '.$v->title),
                ])->values()->all()];
            }));
            $seen += array_flip($ids);
            $after = $ids === [] ? $after : max($ids);
            $this->book->db()->transaction(function () use ($channel, $rows): void {
                foreach ($rows as $row) {
                    $listing = Listing::query()->firstOrNew(['channel_id' => $channel->id, 'external_id' => (string) $row['id']], ['workspace_id' => $channel->workspace_id]);
                    $isNew = ! $listing->exists;
                    $listing->fill(['sku' => $row['sku'], 'title' => mb_substr($row['title'], 0, 255), 'quantity' => $row['stock'], 'last_sync_id' => $row['last'],
                        'meta' => ['product_id' => $row['product_id']], 'gone_at' => null]);
                    // An owner who unlinked a variant keeps it unlinked.
                    if ($isNew) {
                        $listing->item_id = $this->book->bySku($channel->workspace_id, $row['sku'])?->id ?? $this->book->create($channel->workspace_id, [
                            'sku' => $row['sku'], 'name' => $row['title'], 'price_minor' => $row['price'], 'currency' => $row['currency'],
                        ], $row['stock'], ['channel_id' => $channel->id])->id;
                        $listing->item()->whereNotNull('archived_at')->update(['archived_at' => null]);
                    }
                    $listing->save();
                }
            });
        } while (count($ids) === self::CHUNK);

        if ($only === null) {
            foreach ($channel->listings()->live()->get(['id', 'external_id'])->reject(static fn (Listing $l): bool => isset($seen[(int) $l->external_id]))->pluck('id')->chunk(500) as $gone) {
                Listing::query()->whereKey($gone->all())->update(['gone_at' => now()]);
            }
            $channel->update(['listings_read_at' => now()]);
        }
    }

    /** Takes over what happened in the store: sales, cancellations, edits, and corrections of our own. */
    private function absorb(Channel $channel, Tenant $site): void
    {
        do {
            $rows = TenantScope::run($site, fn () => $this->changes->waiting(self::CHUNK));
            if ($rows->isEmpty()) {
                return;
            }
            $ids = $rows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $unknown = $this->book->db()->transaction(function () use ($channel, $rows, $ids): array {
                Channel::query()->whereKey($channel->id)->lockForUpdate()->first();
                $table = fn () => $this->book->db()->table('inv_absorbed')->where('channel_id', $channel->id);
                $done = $table()->whereIn('change_id', $ids)->pluck('change_id')->flip();
                $this->book->db()->table('inv_absorbed')->insertOrIgnore(array_map(static fn (int $id): array => ['channel_id' => $channel->id, 'change_id' => $id], $ids));
                $listings = Listing::query()->where('channel_id', $channel->id)->live()->whereIn('external_id', $rows->pluck('variant_id')->map(static fn ($id): string => (string) $id)->unique()->all())->get()->keyBy('external_id');
                $people = User::on($this->book->db()->getName())->whereKey($rows->pluck('user_id')->filter()->unique()->all())->pluck('id')->flip();
                $unknown = [];
                foreach ($rows as $row) {
                    $listing = $listings->get((string) $row->variant_id);
                    if ($done->has($row->id)) {
                        continue;
                    }
                    if (! $listing) {
                        $row->reason === StockChangeRepository::REMOVED ? null : $unknown[] = (int) $row->variant_id;
                        continue;
                    }
                    $this->apply($channel, $listing, $row, $people->has($row->user_id) ? (int) $row->user_id : null);
                }

                return array_values(array_unique($unknown));
            });
            if ($unknown !== []) {
                $this->import($channel, $site, false, $unknown);
            }
            TenantScope::run($site, fn () => $this->changes->markTaken($ids));
            $this->book->db()->table('inv_absorbed')->where('channel_id', $channel->id)->whereIn('change_id', $ids)->delete();
        } while (count($ids) === self::CHUNK);
    }

    private function apply(Channel $channel, Listing $listing, object $row, ?int $userId): void
    {
        if ($row->reason === StockChangeRepository::REMOVED) {
            $listing->update(['gone_at' => now()]);

            return;
        }
        if ($row->reason === StockChangeRepository::ADDED) {
            return; // Its stock was read when the listing was made.
        }
        $listing->quantity += (int) $row->quantity;
        if ($row->reason === StockChangeRepository::SYNC) {
            $listing->last_sync_id = max($listing->last_sync_id, (int) $row->id);
        }
        $listing->save();
        match ($row->reason) {
            StockChangeRepository::SALE => $this->orders->storeSale($channel, $listing, $row),
            StockChangeRepository::CANCEL => $this->orders->storeCancel($channel, $listing, $row),
            // A bundle has no number to edit: push() puts back what its parts allow.
            StockChangeRepository::EDIT => $listing->item_id === null || Item::query()->whereKey($listing->item_id)->value('is_bundle') ? null
                : $this->book->move($listing->item_id, Movement::STORE_EDIT, (int) $row->quantity, ['channel_id' => $channel->id, 'user_id' => $userId]),
            default => null,
        };
    }

    /** Moves every variant that shows another number than its product has to offer. */
    private function push(Channel $channel, Tenant $site): void
    {
        $after = 0;
        do {
            $listings = Listing::query()->where('inv_listings.channel_id', $channel->id)->outOfStep()->whereNotNull('inv_listings.quantity')
                ->where('inv_listings.id', '>', $after)->orderBy('inv_listings.id')->limit(self::CHUNK)->get();
            if ($listings->isEmpty()) {
                return;
            }
            $after = $listings->last()->id;
            $wanted = [];
            foreach ($listings as $listing) {
                $wanted[(int) $listing->external_id] = ['by' => (int) $listing->target - $listing->quantity, 'last' => $listing->last_sync_id];
            }
            $gone = TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(fn (): array => $this->stock->correct($wanted)));
            $at = now();
            Listing::query()->whereKey($listings->pluck('id')->all())->update(['sent_at' => $at]);
            if ($gone !== []) {
                Listing::query()->where('channel_id', $channel->id)->whereIn('external_id', array_map('strval', $gone))->update(['gone_at' => $at]);
            }
        } while ($listings->count() === self::CHUNK);
    }
}

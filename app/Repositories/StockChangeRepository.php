<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant\Order;
use App\Services\Inventory\ChannelSync;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The stock history of the current store, table stock_changes. Rows are written in the transaction that
 * changes the stock, while the variant is locked; the shared inventory (SiteStock) takes them over later.
 */
class StockChangeRepository
{
    public const SALE = 'sale';
    public const CANCEL = 'cancel';
    public const EDIT = 'edit';
    public const ADDED = 'added';
    public const REMOVED = 'removed';
    /** A correction made by the shared inventory itself. */
    public const SYNC = 'sync';

    /** @var array<string, true> stores known to have the table */
    private static array $ready = [];

    private function db(): Connection
    {
        return DB::connection('tenant');
    }

    /** False until sites:migrate has run on this store. A missing table must never stop a sale. */
    public function ready(): bool
    {
        $site = (string) tenant()?->getTenantKey();
        if (! isset(self::$ready[$site]) && Schema::connection('tenant')->hasTable('stock_changes')) {
            self::$ready[$site] = true;
        }

        return isset(self::$ready[$site]);
    }

    /**
     * Records changes of one kind and, once they are saved for good, lets the shared inventory know.
     *
     * @param  list<array{variant_id: int, product_id: int, quantity: int, unit_price_minor?: ?int}>  $rows
     */
    public function add(string $reason, array $rows, ?Order $order = null, ?int $userId = null): void
    {
        if ($rows === [] || ! $this->ready()) {
            return;
        }
        $now = now();
        $this->db()->table('stock_changes')->insert(array_map(static fn (array $row): array => [
            'variant_id' => $row['variant_id'], 'product_id' => $row['product_id'], 'quantity' => $row['quantity'], 'reason' => $reason,
            'order_id' => $order?->id, 'order_number' => $order?->order_number, 'unit_price_minor' => $row['unit_price_minor'] ?? null,
            'user_id' => $userId, 'created_at' => $now,
        ], $rows));
        if ($reason === self::SYNC) {
            return;
        }
        $site = (string) tenant()?->getTenantKey();
        $this->db()->afterCommit(static function () use ($site): void {
            try {
                app(ChannelSync::class)->queueSite($site);
            } catch (Throwable $e) {
                // The sale is done. The five-minute run picks the change up.
                report($e);
            }
        });
    }

    /** Changes the shared inventory has not taken over yet, oldest first. */
    public function waiting(int $limit): Collection
    {
        return $this->ready() ? $this->db()->table('stock_changes')->whereNull('taken_at')->orderBy('id')->limit($limit)->get() : collect();
    }

    /** Which of these orders the shared inventory still has to take over. @param list<int> $orderIds @return array<int, true> */
    public function ordersWaiting(array $orderIds): array
    {
        return $this->ready() ? $this->db()->table('stock_changes')->whereIn('order_id', $orderIds)->whereNull('taken_at')->distinct()->pluck('order_id')->mapWithKeys(static fn ($id): array => [(int) $id => true])->all() : [];
    }

    /** @param list<int> $ids */
    public function markTaken(array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            $this->db()->table('stock_changes')->whereIn('id', $chunk)->update(['taken_at' => now()]);
        }
    }

    /** Ticks off what is already part of the stock of these (locked) variants. @param list<int> $variantIds */
    public function markVariantsTaken(array $variantIds): void
    {
        if ($this->ready()) {
            $this->db()->table('stock_changes')->whereIn('variant_id', $variantIds)->whereNull('taken_at')->update(['taken_at' => now()]);
        }
    }

    /** The newest correction of each variant. @param list<int> $variantIds @return array<int, int> */
    public function lastSync(array $variantIds): array
    {
        return $this->ready() ? $this->db()->table('stock_changes')->whereIn('variant_id', $variantIds)->where('reason', self::SYNC)
            ->groupBy('variant_id')->selectRaw('variant_id, max(id) as id')->pluck('id', 'variant_id')->map(static fn ($id): int => (int) $id)->all() : [];
    }
}

<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Inventory\ShopifyNotices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Does what a notice of Shopify asks for. It holds the store and order numbers only, nothing about a buyer. */
class HandleShopifyNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public int $timeout = 80;

    /** @param list<int> $orders */
    public function __construct(public readonly string $topic, public readonly string $shop, public readonly array $orders = [], public readonly string $request = '') {}

    /** Shopify gives 30 days. When it cannot be asked, we go on trying for about three. @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200, 21600, 43200, 43200, 64800, 86400];
    }

    public function handle(ShopifyNotices $notices): void
    {
        $notices->handle($this->topic, $this->shop, $this->orders, $this->request);
    }
}

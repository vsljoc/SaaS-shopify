<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\SyncInventoryChannel;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use App\Services\Inventory\Channels;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Connectors\ConnectorFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/** The four direct connections, against simulated answers in the form their documentation gives. */
final class MarketplacesTest extends InventoryTestCase
{
    // ---- Amazon -------------------------------------------------------------------------------

    private function amazon(array $items = [], array $orders = []): void
    {
        Http::fake([
            'api.amazon.com/auth/o2/token' => Http::response(['access_token' => 'Atza|token', 'expires_in' => 3600]),
            'sellingpartnerapi-eu.amazon.com/listings/2021-08-01/items/A1TESTSELLER?*' => Http::response(['items' => $items, 'pagination' => []]),
            'sellingpartnerapi-eu.amazon.com/listings/2021-08-01/items/A1TESTSELLER/*' => Http::response(['status' => 'ACCEPTED', 'issues' => []]),
            'sellingpartnerapi-eu.amazon.com/orders/2026-01-01/orders*' => Http::response(['orders' => $orders, 'pagination' => []]),
        ]);
    }

    public function test_amazon_sales_come_off_the_stock_before_the_new_number_is_sent(): void
    {
        $item = $this->item('MUG 1/2', 10);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'MUG 1/2', $item, 10);
        $this->amazon([], [['orderId' => '402-1', 'createdTime' => '2027-01-04T05:00:00Z', 'lastUpdatedTime' => '2027-01-04T05:01:00Z', 'fulfillment' => ['fulfillmentStatus' => 'UNSHIPPED'],
            'orderItems' => [['orderItemId' => 'L1', 'quantityOrdered' => 3, 'product' => ['sellerSku' => 'MUG 1/2', 'title' => 'Blue mug', 'price' => ['unitPrice' => ['amount' => '499.00', 'currencyCode' => 'INR']]]]]]]);
        $channel = $this->sync($channel);
        $this->assertSame(7, $item->refresh()->on_hand);
        $this->assertSame([null, 0, 'active'], [$channel->last_error, $channel->failures, $channel->status]);
        $this->assertSame([7, null], [Listing::query()->sole()->quantity, Listing::query()->sole()->error]);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_contains($r->url(), '/items/A1TESTSELLER/MUG%201%2F2?marketplaceIds=A21TJRUUN4KGV') && $r->header('x-amz-access-token') === ['Atza|token']
            && $r['patches'][0] === ['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => 7]]]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'orders?') && str_contains($r->url(), 'lastUpdatedAfter=2027-01-03T06%3A00%3A00Z') && str_contains($r->url(), 'fulfilledBy=MERCHANT') && ! str_contains($r->url(), 'BUYER'));
        // Nothing changed: the next run asks for orders again only after its five minutes, and sends nothing.
        $before = count(Http::recorded());
        $this->sync($channel);
        $this->assertCount($before, Http::recorded());
        // The keys and the token are not readable in the database, and never in JSON.
        $row = DB::table('inv_channels')->where('id', $channel->id)->first();
        $this->assertStringNotContainsString('lwa-secret', $row->credentials);
        $this->assertStringNotContainsString('Atza', $row->access_token);
        $this->assertStringNotContainsString('credentials', $channel->toJson());
    }

    public function test_a_delivery_as_big_as_the_sale_is_still_sent(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'MUG', $item, 10);
        // Amazon sold 3 and shows 7. Before we know, the owner adds 3: after the sale our stock is 10 again.
        $this->book->setTo($item->id, 13);
        $this->amazon([], [['orderId' => '402-2', 'createdTime' => '2027-01-04T05:00:00Z', 'lastUpdatedTime' => '2027-01-04T05:01:00Z', 'fulfillment' => ['fulfillmentStatus' => 'UNSHIPPED'],
            'orderItems' => [['orderItemId' => 'L1', 'quantityOrdered' => 3, 'product' => ['sellerSku' => 'MUG', 'title' => 'Mug', 'price' => ['unitPrice' => ['amount' => '1', 'currencyCode' => 'INR']]]]]]]);
        $this->sync($channel);
        $this->assertSame([10, 10], [$item->refresh()->on_hand, Listing::query()->sole()->quantity]);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r['patches'][0]['value'][0]['quantity'] === 10);
    }

    public function test_amazon_stock_in_its_own_warehouses_is_left_alone(): void
    {
        $this->item('FBA', 4);
        $this->item('OWN', 4);
        $channel = $this->channel('amazon', ['listings_read_at' => null, 'status' => Channel::REVIEW]);
        $this->amazon([
            ['sku' => 'FBA', 'summaries' => [['itemName' => 'Lamp', 'asin' => 'B01']], 'fulfillmentAvailability' => [['fulfillmentChannelCode' => 'AMAZON_EU', 'quantity' => 90]]],
            ['sku' => 'own', 'summaries' => [['itemName' => 'Mug', 'asin' => 'B02']], 'fulfillmentAvailability' => [['fulfillmentChannelCode' => 'DEFAULT', 'quantity' => 2]]],
            ['sku' => 'NEW', 'summaries' => [['itemName' => 'Vase']]],
        ]);
        $this->sync($channel);
        $rows = Listing::query()->orderBy('id')->get();
        $this->assertSame([[90, true, true], [2, false, true], [null, false, false]], $rows->map(fn ($l) => [$l->quantity, $l->fulfilled_by_channel, $l->item_id !== null])->all());
        $this->assertSame(['own'], app(Channels::class)->differences($channel)->pluck('sku')->all());
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');
    }

    public function test_amazon_says_no_to_one_item_and_the_others_go_through(): void
    {
        $channel = $this->channel('amazon', ['orders_checked_at' => now()]);
        foreach (['A', 'B'] as $sku) {
            $this->listing($channel, $sku, $this->item($sku, 5), 1);
        }
        Http::fake(function (Request $r) {
            return match (true) {
                str_contains($r->url(), 'o2/token') => Http::response(['access_token' => 't', 'expires_in' => 3600]),
                str_contains($r->url(), '/A1TESTSELLER/A?') => Http::response(['status' => 'INVALID', 'issues' => [['severity' => 'WARNING', 'message' => 'w'], ['severity' => 'ERROR', 'message' => 'Not allowed']]]),
                default => Http::response(['status' => 'ACCEPTED']),
            };
        });
        $this->sync($channel);
        [$a, $b] = Listing::query()->orderBy('id')->get()->all();
        $this->assertSame(['Not allowed', 1, 1], [$a->error, $a->failures, $a->quantity]);
        $this->assertTrue($a->retry_at->equalTo(now()->addMinutes(5)));
        $this->assertSame([null, 5], [$b->error, $b->quantity]);
        // It waits before the next try, longer each time.
        $before = count(Http::recorded());
        $this->sync($channel);
        $this->assertCount($before, Http::recorded());
        $this->travel(6)->minutes();
        $channel->update(['orders_checked_at' => now()]);
        $this->sync($channel);
        $this->assertTrue($a->refresh()->retry_at->equalTo(now()->addMinutes(10)));
    }

    // ---- Flipkart -----------------------------------------------------------------------------

    public function test_flipkart_reads_listings_and_three_kinds_of_orders_and_sends_stock(): void
    {
        $mug = $this->item('MUG', 10);
        $cup = $this->item('1001', 5);
        $channel = $this->channel('flipkart', ['listings_read_at' => null]);
        $asked = [];
        Http::fake(function (Request $r) use (&$asked) {
            $asked[] = $r;
            $order = fn (string $id, string $sku, int $quantity, string $status) => ['orderItems' => [['orderItemId' => $id.'-1', 'orderId' => $id, 'sku' => $sku, 'title' => $sku, 'quantity' => $quantity, 'status' => $status,
                'orderDate' => '2027-01-04T10:30:00.000+05:30', 'priceComponents' => ['sellingPrice' => 300, 'totalPrice' => 600]]]];

            return match (true) {
                str_contains($r->url(), 'oauth/token') => Http::response(['access_token' => 'fk', 'expires_in' => 5000]),
                str_ends_with($r->url(), '/listings/v3/search') => Http::response(['listings' => [['sku_id' => 'MUG', 'product_id' => 'P1'], ['sku_id' => '1001', 'product_id' => 'P2']], 'has_more' => false]),
                str_ends_with($r->url(), '/listings/v3/details') => Http::response(['available' => ['MUG' => ['title' => 'Mug', 'locations' => [['id' => 'LOC1', 'inventory' => 10]]], '1001' => ['title' => 'Cup', 'locations' => [['id' => 'LOC1', 'inventory' => 5]]]]]),
                str_contains($r->url(), '/v3/shipments/filter/page2') => Http::response(['shipments' => [$order('OD2', '1001', 1, 'PACKED')], 'hasMore' => false]),
                str_ends_with($r->url(), '/v3/shipments/filter/') => Http::response(match ($r['filter']['type']) {
                    'preDispatch' => ['shipments' => [$order('OD1', 'MUG', 2, 'APPROVED')], 'hasMore' => true, 'nextPageUrl' => '/v3/shipments/filter/page2?token=x'],
                    'cancelled' => ['shipments' => [$order('OD3', 'MUG', 1, 'CANCELLED')], 'hasMore' => false],
                    default => ['shipments' => [], 'hasMore' => false],
                }),
                str_ends_with($r->url(), '/listings/v3/update/inventory') => Http::response(['MUG' => ['status' => 'SUCCESS'], '1001' => ['status' => 'FAILURE', 'errors' => [['description' => 'Listing is blocked']]]]),
            };
        });
        $this->sync($channel);
        $this->assertSame([8, 4], [$mug->refresh()->on_hand, $cup->refresh()->on_hand]);
        $this->assertSame([[8, null], [null, 'Listing is blocked']], Listing::query()->orderBy('id')->get()->map(fn ($l) => [$l->quantity, $l->error])->all());
        $this->assertSame(['open', 'open', 'cancelled'], Order::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(60000, Order::query()->first()->total_minor);
        $update = collect($asked)->first(fn (Request $r) => str_contains($r->url(), 'update/inventory'));
        $this->assertSame('{"MUG":{"product_id":"P1","locations":[{"id":"LOC1","inventory":8}]},"1001":{"product_id":"P2","locations":[{"id":"LOC1","inventory":4}]}}', $update->body());
        $this->assertSame(['Bearer fk'], $update->header('Authorization'));
        $this->assertSame('https://api.flipkart.net/sellers/listings/v3/update/inventory', $update->url());
    }

    public function test_flipkart_never_sends_the_token_to_another_address(): void
    {
        $channel = $this->channel('flipkart');
        Http::fake(fn (Request $r) => str_contains($r->url(), 'oauth/token') ? Http::response(['access_token' => 'fk', 'expires_in' => 5000])
            : Http::response(['shipments' => [], 'hasMore' => true, 'nextPageUrl' => 'https://evil.example/steal']));
        $channel = $this->sync($channel);
        $this->assertStringContainsString('unexpected address', $channel->last_error);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil.example'));
    }

    // ---- Shopify ------------------------------------------------------------------------------

    private function shopify(array $answers): void
    {
        Http::fake(function (Request $r) use ($answers) {
            if (str_ends_with($r->url(), '/admin/oauth/access_token')) {
                return Http::response(['access_token' => 'shp', 'expires_in' => 86399]);
            }
            $this->assertSame('https://asha.myshopify.com/admin/api/2026-10/graphql.json', $r->url());
            foreach ($answers as $words => $answer) {
                if (str_contains($r['query'], $words)) {
                    return is_callable($answer) ? $answer($r) : Http::response(['data' => $answer]);
                }
            }
            $this->fail('Unexpected question: '.$r['query']);
        });
    }

    private function shopifyOrder(string $id, int $quantity, int $current, ?string $cancelled = null): array
    {
        return ['id' => $id, 'name' => '#'.Str::afterLast($id, '/'), 'createdAt' => '2027-01-04T05:30:00Z', 'cancelledAt' => $cancelled, 'lineItems' => ['nodes' => [[
            'id' => $id.'/L1', 'sku' => 'MUG', 'name' => 'Mug', 'quantity' => $quantity, 'currentQuantity' => $current, 'variant' => ['id' => 'gid://shopify/ProductVariant/1'],
            'discountedUnitPriceSet' => ['shopMoney' => ['amount' => '250.50', 'currencyCode' => 'INR']],
        ]], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]];
    }

    public function test_shopify_sets_stock_and_leaves_out_lines_it_refuses(): void
    {
        $channel = $this->channel('shopify', ['orders_checked_at' => now()]);
        foreach (['A' => 5, 'B' => 6] as $sku => $quantity) {
            $this->listing($channel, $sku, $this->item($sku, $quantity), 1, ['meta' => ['inventory_item' => 'gid://shopify/InventoryItem/'.$sku]]);
        }
        $sent = [];
        $this->shopify(['inventorySetQuantities' => function (Request $r) use (&$sent) {
            $sent[] = $r['variables']['input']['quantities'];
            $this->assertMatchesRegularExpression('/@idempotent\(key: "[0-9a-f-]{36}"\)/', $r['query']);

            return Http::response(['data' => ['inventorySetQuantities' => ['userErrors' => count($sent) === 1 ? [['code' => 'ITEM_NOT_STOCKED_AT_LOCATION', 'field' => ['input', 'quantities', '0', 'locationId'], 'message' => 'Not stocked here']] : []]]]);
        }]);
        $this->sync($channel);
        $this->assertSame([2, 1], array_map('count', $sent));
        $this->assertSame(['inventoryItemId' => 'gid://shopify/InventoryItem/B', 'locationId' => 'gid://shopify/Location/1', 'quantity' => 6, 'changeFromQuantity' => null], $sent[1][0]);
        $this->assertSame([[1, 'Not stocked here'], [6, null]], Listing::query()->orderBy('id')->get()->map(fn ($l) => [$l->quantity, $l->error])->all());
    }

    public function test_shopify_refunds_give_back_only_what_was_put_back(): void
    {
        $item = $this->item('MUG', 20);
        $channel = $this->channel('shopify');
        $this->listing($channel, 'MUG', $item, 20, ['external_id' => 'gid://shopify/ProductVariant/1', 'sku' => 'other-sku', 'meta' => ['inventory_item' => 'I']]);
        $this->shopify([
            'inventorySetQuantities' => ['inventorySetQuantities' => ['userErrors' => []]],
            'refunds(' => fn (Request $r) => Http::response(['data' => ['order' => ['refunds' => [['refundLineItems' => ['nodes' => [
                ['quantity' => 1, 'restockType' => 'NO_RESTOCK', 'lineItem' => ['id' => $r['variables']['id'].'/L1']], ['quantity' => 1, 'restockType' => 'RETURN', 'lineItem' => ['id' => $r['variables']['id'].'/L1']],
            ]]]]]]]),
            'orders(' => ['orders' => ['nodes' => [$this->shopifyOrder('gid://shopify/Order/1', 5, 3), $this->shopifyOrder('gid://shopify/Order/2', 2, 2)], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]],
        ]);
        $this->sync($channel);
        // 5 sold, 1 put back, 1 lost: 4 gone. And 2 of the second order.
        $this->assertSame(14, $item->refresh()->on_hand);
        $this->assertSame(25050, Order::query()->first()->lines()->sole()->unit_price_minor);
        $this->assertHistoryAddsUp();
    }

    // ---- WooCommerce --------------------------------------------------------------------------

    public function test_woocommerce_reads_variations_and_sends_them_in_their_own_lists(): void
    {
        $shirt = $this->item('SHIRT-M', 9);
        $mug = $this->item('MUG', 4);
        $channel = $this->channel('woocommerce', ['listings_read_at' => null]);
        $sent = [];
        Http::fake(function (Request $r) use (&$sent) {
            $this->assertSame(['Basic '.base64_encode('ck_test:cs_test')], $r->header('Authorization'));
            $path = Str::after(Str::before($r->url(), '?'), '/wp-json/wc/v3/');
            if ($r->method() === 'POST') {
                $sent[$path] = $r['update'];

                return Http::response(['update' => array_map(fn ($u) => ['id' => $u['id'], 'stock_quantity' => $u['stock_quantity']], $r['update'])]);
            }

            return match ($path) {
                'data/currencies/current' => Http::response(['code' => 'INR']),
                'products' => Http::response([['id' => 7, 'name' => 'Shirt', 'sku' => '', 'type' => 'variable', 'manage_stock' => false, 'stock_quantity' => null],
                    ['id' => 8, 'name' => 'Mug', 'sku' => 'MUG', 'type' => 'simple', 'manage_stock' => true, 'stock_quantity' => 5], ['id' => 9, 'name' => 'Gift set', 'sku' => 'SET', 'type' => 'grouped', 'manage_stock' => false, 'stock_quantity' => null]], 200, ['X-WP-TotalPages' => '1']),
                'products/7/variations' => Http::response([['id' => 71, 'sku' => 'SHIRT-M', 'manage_stock' => true, 'stock_quantity' => 9, 'attributes' => [['option' => 'M']]]], 200, ['X-WP-TotalPages' => '1']),
                'orders' => Http::response([['id' => 55, 'number' => '55', 'status' => 'processing', 'currency' => 'INR', 'date_created_gmt' => '2027-01-04T05:00:00', 'line_items' => [['id' => 1, 'product_id' => 7, 'variation_id' => 71, 'sku' => '', 'name' => 'Shirt - M', 'quantity' => 2, 'total' => '998.00']]]], 200, ['X-WP-TotalPages' => '1']),
            };
        });
        $this->assertNull($this->sync($channel)->last_error);
        $this->assertSame([7, 4], [$shirt->refresh()->on_hand, $mug->refresh()->on_hand]);
        $this->assertSame(['Shirt · M', 'Mug'], Listing::query()->orderBy('id')->pluck('title')->all());
        $this->assertSame(['products/7/variations/batch' => [['id' => 71, 'manage_stock' => true, 'stock_quantity' => 7]], 'products/batch' => [['id' => 8, 'manage_stock' => true, 'stock_quantity' => 4]]], $sent);
        $this->assertSame(49900, Order::query()->sole()->lines()->sole()->unit_price_minor);
    }

    public function test_an_address_inside_our_network_is_refused(): void
    {
        foreach (['https://127.0.0.1', 'http://169.254.169.254', 'https://inside.example.com', 'http://shop.example.com', 'https://localhost'] as $url) {
            $channel = new Channel(['kind' => 'woocommerce', 'credentials' => ['url' => $url] + $this->keys('woocommerce')]);
            try {
                app(ChannelSync::class)->connector('woocommerce')->check($channel);
                $this->fail($url.' was asked');
            } catch (ConnectorFailed $e) {
                $this->assertSame(ConnectorFailed::LATER, $e->why);
            }
        }
        Http::assertNothingSent();
    }

    // ---- Failures -----------------------------------------------------------------------------

    public function test_wrong_keys_stop_the_channel_and_a_busy_marketplace_is_tried_again(): void
    {
        $channel = $this->channel('amazon');
        Http::fake(['api.amazon.com/*' => Http::sequence()->push([], 503)->push(['error' => 'invalid_grant'], 400)]);
        $channel = $this->sync($channel);
        $this->assertSame(['active', 1], [$channel->status, $channel->failures]);
        $this->assertTrue($channel->next_try_at->equalTo(now()->addSeconds(30)));
        $this->assertFalse(app(ChannelSync::class)->queue($channel->id), 'it waits first');
        $this->travel(31)->seconds();
        $this->assertTrue(app(ChannelSync::class)->queue($channel->id));
        $channel = $this->sync($channel);
        $this->assertSame('problem', $channel->status);
        $this->assertStringContainsString('did not accept', $channel->last_error);
        $this->travel(1)->hours();
        $this->assertFalse(app(ChannelSync::class)->queue($channel->id));
        $this->assertSame(0, app(ChannelSync::class)->queueDue());
    }

    public function test_a_token_that_ends_early_is_renewed_once(): void
    {
        $channel = $this->channel('amazon', ['access_token' => 'old', 'token_expires_at' => now()->addMinutes(30)]);
        Http::fake([
            'api.amazon.com/*' => Http::response(['access_token' => 'new', 'expires_in' => 3600]),
            'sellingpartnerapi-eu.amazon.com/*' => fn (Request $r) => $r->header('x-amz-access-token') === ['new'] ? Http::response(['orders' => []]) : Http::response([], 403),
        ]);
        $channel = $this->sync($channel);
        $this->assertSame(['active', null, 'new'], [$channel->status, $channel->last_error, $channel->access_token]);
    }

    public function test_long_lists_go_on_where_they_stopped_and_unseen_listings_go_only_after_a_full_read(): void
    {
        config(['inventory.run_seconds' => 0]);
        $channel = $this->channel('amazon', ['listings_read_at' => null, 'status' => Channel::REVIEW]);
        $old = $this->listing($channel, 'OLD', null, 1);
        DB::table('inv_listings')->update(['updated_at' => now()->subDay()]);
        $pages = ['' => [['sku' => 'A'], 'p2'], 'p2' => [['sku' => 'B'], 'p3'], 'p3' => [['sku' => 'C'], null]];
        Http::fake(function (Request $r) use ($pages) {
            if (str_contains($r->url(), 'token') && str_contains($r->url(), 'o2')) {
                return Http::response(['access_token' => 't', 'expires_in' => 3600]);
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            [$item, $next] = $pages[$q['pageToken'] ?? ''];

            return Http::response(['items' => [$item], 'pagination' => ['nextToken' => $next]]);
        });
        foreach ([1, 2] as $round) {
            $this->travel(1)->seconds();
            $channel = $this->sync($channel);
            $this->assertNull($old->refresh()->gone_at);
            $this->assertNull($channel->listings_read_at);
            Queue::assertPushed(SyncInventoryChannel::class, $round);
            $channel->update(['queued_at' => null]);
        }
        $channel = $this->sync($channel);
        $this->assertNotNull($old->refresh()->gone_at);
        $this->assertNotNull($channel->listings_read_at);
        $this->assertNull($channel->setting('reading'));
        $this->assertSame(['A', 'B', 'C'], Listing::query()->live()->orderBy('id')->pluck('sku')->all());
    }

    public function test_only_one_run_at_a_time_and_one_waiting_job(): void
    {
        $channel = $this->channel('amazon', ['busy_until' => now()->addMinute()]);
        $sync = app(ChannelSync::class);
        $this->assertFalse($sync->run($channel->id));
        $this->assertTrue($sync->queue($channel->id));
        $this->assertFalse($sync->queue($channel->id));
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        // A run that died is replaced after its time.
        $this->travel(5)->minutes();
        Http::fake(['*' => Http::response(['access_token' => 't', 'expires_in' => 3600, 'orders' => []])]);
        $this->assertTrue($sync->run($channel->id));
        $this->assertNull($channel->refresh()->busy_until);
    }

    public function test_a_sale_in_one_place_queues_the_other_places_that_sell_the_product(): void
    {
        $item = $this->item('MUG', 5);
        $this->book->takeTouched();
        $channels = collect(['amazon', 'flipkart', 'shopify', 'meesho', 'woocommerce'])->mapWithKeys(fn ($kind) => [$kind => $this->channel($kind)]);
        $channels['shopify']->update(['status' => Channel::PAUSED]);
        foreach (['amazon', 'flipkart', 'shopify', 'meesho'] as $kind) {
            $this->listing($channels[$kind], 'MUG', $item, 5);
        }
        $this->amazon([], [['orderId' => 'O', 'createdTime' => '2027-01-04T05:00:00Z', 'fulfillment' => ['fulfillmentStatus' => 'UNSHIPPED'], 'orderItems' => [['orderItemId' => 'L', 'quantityOrdered' => 1, 'product' => ['sellerSku' => 'MUG']]]]]);
        $this->sync($channels['amazon']);
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        Queue::assertPushed(SyncInventoryChannel::class, fn ($job) => $job->channelId === $channels['flipkart']->id);
    }

    public function test_a_marketplace_switched_off_is_not_asked_and_goes_on_later(): void
    {
        $channel = $this->channel('amazon', ['orders_checked_at' => now()->subHours(3)]);
        $this->switches(['inventory.amazon']);
        $this->assertFalse(app(ChannelSync::class)->allowed('amazon'));
        $this->assertTrue(app(ChannelSync::class)->allowed('flipkart'));
        $this->assertSame(0, app(ChannelSync::class)->queueDue());
        $this->sync($channel);
        Http::assertNothingSent();
        $this->switches(['inventory']);
        $this->assertFalse(app(ChannelSync::class)->allowed('site'));
        $this->switches([]);
        $this->amazon();
        $channel->update(['queued_at' => null]);
        $this->assertSame(1, app(ChannelSync::class)->queueDue());
        $this->sync($channel);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'lastUpdatedAfter=2027-01-04T02%3A50%3A00Z'));
    }
}

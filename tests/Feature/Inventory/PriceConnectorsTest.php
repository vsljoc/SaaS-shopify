<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\Connectors\ConnectorFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Reading and setting prices at the seven marketplaces, against simulated answers in the form their documentation gives. */
final class PriceConnectorsTest extends InventoryTestCase
{
    /** @var list<Request> */
    private array $asked = [];

    /** @param array<string, mixed> $answers part of "METHOD address" => answer */
    private function answers(array $answers): void
    {
        $this->asked = [];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($answers) {
            $this->asked[] = $r;
            foreach ($answers as $part => $answer) {
                if (str_contains($r->method().' '.$r->url(), $part)) {
                    $answer = $answer instanceof \Closure ? $answer($r) : $answer;

                    return is_array($answer) ? Http::response($answer) : $answer;
                }
            }
            $this->fail('Nobody expected '.$r->method().' '.$r->url());
        });
    }

    /** @return list<Request> */
    private function asked(string $part): array
    {
        return array_values(array_filter($this->asked, static fn (Request $r): bool => str_contains($r->method().' '.$r->url(), $part)));
    }

    /** What the marketplace shows, by listing. */
    private function shown(Channel $channel): array
    {
        $rows = [];
        foreach (app(ChannelSync::class)->connector($channel->kind)->listings($channel, null)[0] as $row) {
            $rows[$row['external_id']] = [$row['price'] ?? null, array_intersect_key($row['meta'] ?? [], ['mrp' => 1, 'sale' => 1, 'several_prices' => 1])];
        }

        return $rows;
    }

    /** @param array<string, array{0: int, 1?: array, 2?: string}> $prices listing => price, meta, SKU */
    private function send(Channel $channel, array $prices, string $currency = 'INR'): array
    {
        $updates = [];
        foreach ($prices as $id => $p) {
            $updates[] = [$this->listing($channel, $p[2] ?? (string) $id, null, 1, ['external_id' => (string) $id, 'meta' => $p[1] ?? [], 'price_currency' => $currency]), $p[0], $currency];
        }
        $results = app(ChannelSync::class)->connector($channel->kind)->sendPrices($channel, $updates);
        $names = Listing::query()->pluck('external_id', 'id');

        return collect($results)->mapWithKeys(fn (?string $no, int $id): array => [$names[$id] => $no])->all();
    }

    public function test_amazon_changes_only_the_price_for_everybody(): void
    {
        $token = ['amazon.com/auth/o2/token' => ['access_token' => 'Atza', 'expires_in' => 3600]];
        $offer = fn (array $over = []): array => $over + ['currency' => 'INR', 'audience' => 'ALL', 'marketplace_id' => 'A21TJRUUN4KGV', 'our_price' => [['schedule' => [['value_with_tax' => 499.5]]]]];
        $this->answers($token + ['GET https://sellingpartnerapi-eu.amazon.com/listings' => ['items' => [
            ['sku' => 'A', 'attributes' => ['purchasable_offer' => [$offer(['audience' => 'B2B', 'our_price' => [['schedule' => [['value_with_tax' => 400]]]]]), $offer(['maximum_retail_price' => [['schedule' => [['value_with_tax' => 599]]]],
                'discounted_price' => [['schedule' => [['start_at' => '2027-01-01', 'end_at' => '2027-01-31', 'value_with_tax' => 450]]]]])]]],
            ['sku' => 'B', 'offers' => [['marketplaceId' => 'A21TJRUUN4KGV', 'offerType' => 'B2C', 'price' => ['currencyCode' => 'INR', 'amount' => '120.00']]]],
            ['sku' => 'C', 'attributes' => ['purchasable_offer' => [$offer(['discounted_price' => [['schedule' => [['start_at' => '2026-10-01', 'end_at' => '2026-10-31', 'value_with_tax' => 450]]]]])]]],
            ['sku' => 'D'],
        ], 'pagination' => []]]);
        $channel = $this->channel('amazon');
        $this->assertSame(['A' => [['minor' => 49950, 'currency' => 'INR'], ['mrp' => 59900, 'sale' => 45000]], 'B' => [['minor' => 12000, 'currency' => 'INR'], []], 'C' => [['minor' => 49950, 'currency' => 'INR'], []], 'D' => [null, []]], $this->shown($channel));
        $this->assertStringContainsString('includedData=summaries%2CfulfillmentAvailability%2Cattributes%2Coffers', $this->asked('GET')[0]->url());

        $this->answers($token + ['/B%2F1?' => ['status' => 'INVALID', 'issues' => [['severity' => 'ERROR', 'message' => 'Price above MRP']]], 'PATCH' => ['status' => 'ACCEPTED', 'issues' => []]]);
        $this->assertSame(['A' => null, 'B/1' => 'Price above MRP'], $this->send($channel, ['A' => [56900], 'B/1' => [12050]]));
        $this->assertSame(['productType' => 'PRODUCT', 'patches' => [['op' => 'merge', 'path' => '/attributes/purchasable_offer', 'value' => [['currency' => 'INR', 'audience' => 'ALL', 'marketplace_id' => 'A21TJRUUN4KGV', 'our_price' => [['schedule' => [['value_with_tax' => 569]]]]]]]]], $this->asked('PATCH')[0]->data());
        $this->assertSame(120.5, $this->asked('PATCH')[1]['patches'][0]['value'][0]['our_price'][0]['schedule'][0]['value_with_tax']);
    }

    public function test_flipkart_gets_whole_rupees_together_with_the_mrp(): void
    {
        $channel = $this->channel('flipkart');
        $this->answers(['oauth' => ['access_token' => 'fk', 'expires_in' => 5000000], 'update/price' => ['1001' => ['status' => 'SUCCESS'], 'B' => ['status' => 'FAILURE', 'errors' => [['description' => 'Selling price too low']]]]]);
        $this->assertSame(['C' => 'Flipkart shows no MRP for this listing. Set it once in Flipkart, then read the listings again.', '1001' => null, 'B' => 'Selling price too low'],
            $this->send($channel, ['1001' => [45900, ['product_id' => 'P1', 'mrp' => 59900]], 'B' => [1000, ['product_id' => 'P2', 'mrp' => 5000]], 'C' => [1000, ['product_id' => 'P3']]]));
        $asked = $this->asked('update/price');
        $this->assertCount(1, $asked);
        $this->assertSame('{"1001":{"product_id":"P1","price":{"mrp":599,"selling_price":459,"currency":"INR"}},"B":{"product_id":"P2","price":{"mrp":50,"selling_price":10,"currency":"INR"}}}', $asked[0]->body());
    }

    public function test_shopify_sets_prices_product_by_product(): void
    {
        $token = ['oauth/access_token' => ['access_token' => 'shp', 'expires_in' => 86399]];
        $variant = fn (string $id, ?string $price): array => ['id' => 'gid://shopify/ProductVariant/'.$id, 'sku' => $id, 'title' => 'Default Title', 'price' => $price, 'compareAtPrice' => null, 'product' => ['id' => 'gid://shopify/Product/P'.$id, 'title' => 'Mug'], 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/'.$id, 'tracked' => true, 'inventoryLevel' => null]];
        $channel = $this->channel('shopify');
        $this->answers($token + ['graphql.json' => ['data' => ['productVariants' => ['nodes' => [$variant('1', '250.50'), $variant('2', '0.00')], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]]]]);
        $this->assertSame(['gid://shopify/ProductVariant/1' => [['minor' => 25050, 'currency' => 'INR'], []], 'gid://shopify/ProductVariant/2' => [null, []]], $this->shown($channel));

        $this->answers($token + ['graphql.json' => fn (Request $r) => ['data' => ['productVariantsBulkUpdate' => ['userErrors' => $r['variables']['product'] === 'P1' ? [['code' => 'X', 'field' => ['variants', '1', 'price'], 'message' => 'Too much']] : []]]]]);
        $this->assertSame(['V4' => 'We do not know its product at Shopify yet. Read the listings again.', 'V1' => null, 'V2' => 'Too much', 'V3' => null],
            $this->send($channel, ['V1' => [1005, ['product' => 'P1']], 'V2' => [99900, ['product' => 'P1']], 'V3' => [500, ['product' => 'P2']], 'V4' => [500]]));
        $this->assertSame([['product' => 'P1', 'variants' => [['id' => 'V1', 'price' => '10.05'], ['id' => 'V2', 'price' => '999.00']]], ['product' => 'P2', 'variants' => [['id' => 'V3', 'price' => '5.00']]]], array_map(fn ($r) => $r['variables'], $this->asked('graphql')));
        $this->assertStringContainsString('allowPartialUpdates: true', $this->asked('graphql')[0]['query']);

        // Without the right to change products nothing else breaks: it is said, and the stock goes on.
        Listing::query()->delete();
        $this->answers($token + ['graphql.json' => ['errors' => [['message' => 'Access denied for productVariantsBulkUpdate field. Required access: write_products', 'extensions' => ['code' => 'ACCESS_DENIED']]]]]);
        $this->expectException(ConnectorFailed::class);
        $this->expectExceptionMessage('write_products');
        $this->send($channel, ['V1' => [1005, ['product' => 'P1']]]);
    }

    public function test_woocommerce_learns_its_money_and_keeps_sale_prices(): void
    {
        $channel = $this->channel('woocommerce');
        $product = fn (int $id, string $type, bool $stock, string $regular, string $sale = ''): array => ['id' => $id, 'name' => 'P'.$id, 'sku' => 'S'.$id, 'type' => $type, 'manage_stock' => $stock, 'stock_quantity' => $stock ? 3 : null, 'price' => $sale ?: $regular, 'regular_price' => $regular, 'sale_price' => $sale, 'attributes' => [['option' => 'M']]];
        $this->answers(['data/currencies/current' => Http::response(['code' => 'rest_no_route'], 404), 'settings/general/woocommerce_currency' => ['value' => 'EUR'],
            'products/9/variations' => Http::response([$product(91, 'variation', true, '20.00', '15.00')], 200, ['X-WP-TotalPages' => '1']),
            'products?' => Http::response([$product(7, 'simple', true, '12.50'), $product(8, 'variable', true, ''), $product(9, 'variable', false, '')], 200, ['X-WP-TotalPages' => '1'])]);
        $this->assertSame(['p:7' => [['minor' => 1250, 'currency' => 'EUR'], []], 'p:8' => [null, ['several_prices' => true]], 'v:9:91' => [['minor' => 2000, 'currency' => 'EUR'], ['sale' => 1500]]], $this->shown($channel));
        $this->assertSame('EUR', $channel->setting('currency'));

        $this->answers(['batch' => fn (Request $r) => ['update' => array_map(fn ($u) => $u['id'] === 92 ? ['id' => 92, 'error' => ['message' => 'Gone']] : ['id' => $u['id']], $r['update'])]]);
        $this->assertSame(['7' => null, '9/91' => null, '9/92' => 'Gone'], $this->send($channel, ['7' => [1300, ['product' => 7]], '9/91' => [2100, ['product' => 9, 'variation' => 91]], '9/92' => [2100, ['product' => 9, 'variation' => 92]]], 'EUR'));
        $this->assertSame([['update' => [['id' => 7, 'regular_price' => '13.00']]], ['update' => [['id' => 91, 'regular_price' => '21.00'], ['id' => 92, 'regular_price' => '21.00']]]], array_map(fn ($r) => $r->data(), $this->asked('batch')));
    }

    public function test_ebay_sets_a_price_in_the_money_of_the_country(): void
    {
        $this->marketplaceApp('ebay');
        $token = ['identity/v1/oauth2/token' => ['access_token' => 'v^1', 'expires_in' => 7200]];
        $listing = fn (string $id, string $sku, ?array $price, string $market): array => ['listingId' => $id, 'listing' => ['__typename' => 'SingleSkuListing', 'marketplace' => $market, 'sellerProduct' => ['title' => 'T', 'ebayGeneratedTitle' => null],
            'items' => [['itemId' => 'i'.$id, 'sku' => $sku, 'itemSellerProduct' => ['traits' => []], 'itemTerms' => ['availability' => ['quantityAvailable' => 1], 'pricingTerms' => ['fixedPrice' => ['original' => $price]]]]]]];
        $channel = $this->channel('ebay');
        $this->answers($token + ['user_preferences' => ['outOfStockControlPreference' => true], 'graphql' => ['data' => ['sellerListingSearch' => ['activeListings' => ['listings' => [$listing('1', 'A', ['currency' => 'GBP', 'value' => '7.99'], 'EBAY_GB'), $listing('2', 'B', null, 'EBAY_US')], 'pagination' => ['nextCursor' => null]]]]]]);
        $this->assertSame([1 => [['minor' => 799, 'currency' => 'GBP'], []], 2 => [null, []]], $this->shown($channel));
        $this->assertStringContainsString('pricingTerms { fixedPrice { original { currency value } } }', $this->asked('graphql')[0]['query']);

        $this->answers($token + ['graphql' => fn (Request $r) => ['data' => ['bulkUpdateInventory' => ['successes' => array_map(fn ($i) => ['listingItemIdentifier' => $i['listingItemIdentifier']], $r['variables']['input']['inventory'])]]]]);
        $this->assertSame(['1' => null, '2' => null], $this->send($channel, ['1' => [899, [], 'A'], '2' => [500, [], 'B']], 'GBP'));
        $this->assertSame([8.99, 5], array_column($this->asked('graphql')[0]['variables']['input']['inventory'], 'fixedPrice'));
        $this->assertArrayNotHasKey('availableQuantity', $this->asked('graphql')[0]['variables']['input']['inventory'][0]);
    }

    public function test_etsy_gets_its_whole_table_back_with_the_new_price(): void
    {
        $this->marketplaceApp('etsy');
        $token = ['oauth/token' => ['access_token' => '77.t', 'expires_in' => 3600, 'refresh_token' => '77.r']];
        $etsy = fn (int $id, string $state, array $products): array => ['listing_id' => $id, 'title' => 'Ring', 'state' => $state, 'listing_type' => 'physical', 'inventory' => ['price_on_property' => [], 'quantity_on_property' => [], 'sku_on_property' => [], 'readiness_state_on_property' => [],
            'products' => array_map(static fn (array $p, int $i): array => ['product_id' => $i, 'sku' => $p[0], 'is_deleted' => false, 'offerings' => [['offering_id' => $i, 'quantity' => $p[1], 'is_enabled' => true, 'is_deleted' => false, 'price' => ['amount' => $p[2], 'divisor' => 100, 'currency_code' => 'USD'], 'readiness_state_id' => 5]],
                'property_values' => isset($p[3]) ? [['property_id' => 200, 'property_name' => 'Color', 'scale_id' => null, 'scale_name' => null, 'value_ids' => [$p[3]], 'values' => ['C'.$p[3]]]] : []], $products, array_keys($products))]];
        $channel = $this->channel('etsy');
        $this->answers($token + ['state=active' => ['count' => 2, 'results' => [$etsy(1, 'active', [['RING', 4, 1250]]), $etsy(2, 'active', [['RED', 2, 1000, 11], ['RED', 2, 1100, 12], ['BLUE', 1, 900, 13]])]], 'state=' => ['count' => 0, 'results' => []]]);
        $shown = $this->shown($channel);
        $this->assertSame([['minor' => 1250, 'currency' => 'USD'], []], $shown[1]);
        $this->assertSame([[null, ['several_prices' => true]], [['minor' => 900, 'currency' => 'USD'], []]], [$shown['2/RED'], $shown['2/BLUE']]);

        $this->answers($token + ['GET https://openapi.etsy.com/v3/application/listings/2?' => $etsy(2, 'active', [['RED', 2, 1000, 11], ['BLUE', 1, 900, 13]]), 'GET https://openapi.etsy.com/v3/application/listings/3?' => $etsy(3, 'draft', [['X', 1, 100]]),
            'GET https://api.etsy.com/v3/application/listings/2?' => $etsy(2, 'active', [['RED', 2, 1000, 11], ['BLUE', 1, 900, 13]]), 'GET https://api.etsy.com/v3/application/listings/3?' => $etsy(3, 'draft', [['X', 1, 100]]), 'PUT' => ['products' => []]]);
        $results = $this->send($channel, ['2/BLUE' => [1499, [], 'BLUE'], '2/GONE' => [500, [], 'GONE'], '3' => [200, [], 'X']], 'USD');
        $this->assertSame([null, 'This variation is not at Etsy any more. Read the listings again.', 'This listing is not on sale at Etsy. Its price follows once it is.'], [$results['2/BLUE'], $results['2/GONE'], $results[3]]);
        $put = $this->asked('PUT')[0]->data();
        $this->assertCount(1, $this->asked('PUT'));
        $this->assertSame([[10, 2], [14.99, 1]], array_map(fn ($p) => [$p['offerings'][0]['price'], $p['offerings'][0]['quantity']], $put['products']));
        $this->assertSame([[200], [200]], [$put['price_on_property'], $put['quantity_on_property']]);
    }

    public function test_walmart_takes_one_price_at_a_time_and_may_want_a_break(): void
    {
        $this->marketplaceApp('walmart');
        $token = ['/v3/token' => ['access_token' => 'wm', 'expires_in' => 900]];
        $channel = $this->channel('walmart');
        $this->answers($token + ['/v3/price' => fn (Request $r) => match ($r['sku']) {
            'A' => ['ItemPriceResponse' => ['message' => 'OK']], 'B' => Http::response(['error' => [['description' => 'Price too high']]], 400), default => Http::response([], 429),
        }]);
        $this->assertSame(['A' => null, 'B' => 'Price too high'], array_map(fn ($no) => $no === null ? null : (str_contains($no, 'Price too high') ? 'Price too high' : $no), $this->send($channel, ['A' => [1999], 'B' => [5000], 'C' => [300], 'D' => [300]], 'USD')));
        $this->assertSame(['sku' => 'A', 'pricing' => [['currentPriceType' => 'BASE', 'currentPrice' => ['currency' => 'USD', 'amount' => 19.99]]]], $this->asked('PUT')[0]->data());
        $this->assertCount(3, $this->asked('PUT'), 'nothing more is asked after the 429');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use App\Models\Inventory\OrderLine;
use App\Services\Inventory\Channels;
use App\Services\Inventory\MarketplaceApps;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** eBay, Etsy and Walmart against simulated answers in the form their documentation gives. */
final class SignInMarketplacesTest extends InventoryTestCase
{
    /** @var list<Request> */
    private array $asked = [];

    /** @param array<string, mixed> $answers part of "METHOD url" => answer, or a closure that gets the request; the first that fits */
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

    // ---- eBay ---------------------------------------------------------------------------------

    private function ebay(array $over = []): array
    {
        return $over + [
            'POST https://api.ebay.com/identity/v1/oauth2/token' => ['access_token' => 'v^1.1#token', 'expires_in' => 7200],
            '/sell/account/v2/user_preferences' => ['outOfStockControlPreference' => true],
            '/sell/fulfillment/v1/order' => ['orders' => [], 'total' => 0],
            'POST https://graphqlapi.ebay.com/graphql' => fn (Request $r) => str_contains($r['query'], 'activeListings') ? $this->ebayPage([]) : ['data' => ['bulkUpdateInventory' => ['successes' => array_map(fn ($i) => ['listingItemIdentifier' => $i['listingItemIdentifier'] + ['sku' => null]], $r['variables']['input']['inventory'])]]],
        ];
    }

    private function ebayPage(array $listings, ?string $next = null): array
    {
        return ['data' => ['sellerListingSearch' => ['activeListings' => ['listings' => $listings, 'pagination' => ['nextCursor' => $next]]]]];
    }

    private function ebayListing(string $id, string $title, array $items, string $market = 'EBAY_US'): array
    {
        return ['listingId' => $id, 'listing' => ['__typename' => count($items) > 1 ? 'VariationListing' : 'SingleSkuListing', 'marketplace' => $market, 'sellerProduct' => ['title' => $title, 'ebayGeneratedTitle' => null],
            'items' => array_map(static fn (array $i): array => ['itemId' => $i[0], 'sku' => $i[1], 'itemSellerProduct' => ['traits' => isset($i[3]) ? [['name' => 'Size', 'value' => $i[3]]] : []], 'itemTerms' => ['availability' => ['quantityAvailable' => $i[2]]]], $items)]];
    }

    public function test_ebay_reads_every_page_and_warns_before_listings_are_lost(): void
    {
        $this->marketplaceApp('ebay');
        $mug = $this->item('MUG', 10);
        $this->item('TEE-S', 4);
        $channel = $this->channel('ebay', ['listings_read_at' => null, 'counting_from' => null, 'status' => Channel::REVIEW]);
        $kept = ['EBAY_US' => true, 'EBAY_GB' => false];
        $this->answers([
            'PATCH https://api.ebay.com/sell/account/v2/user_preferences' => function (Request $r) use (&$kept) {
                $kept[$r->header('X-EBAY-C-MARKETPLACE-ID')[0]] = $r['outOfStockControlPreference'];

                return Http::response('', 204);
            },
            'GET https://api.ebay.com/sell/account/v2/user_preferences' => function (Request $r) use (&$kept) {
                return ['outOfStockControlPreference' => $kept[$r->header('X-EBAY-C-MARKETPLACE-ID')[0]]];
            },
            'graphql' => fn (Request $r) => str_contains($r['query'], 'mutation') ? ['data' => ['bulkUpdateInventory' => ['successes' => array_map(fn ($i) => ['listingItemIdentifier' => $i['listingItemIdentifier']], $r['variables']['input']['inventory'])]]]
                : (isset($r['variables']['input']['pagination']['pageCursor']) ? $this->ebayPage([$this->ebayListing('222', 'Tee', [['i1', 'TEE-S', 4, 'S'], ['i2', '', 1, 'M']], 'EBAY_GB')])
                    : $this->ebayPage([$this->ebayListing('111', 'Mug', [['i0', 'MUG', 7]])], 'next|page')),
        ] + $this->ebay());
        $channel = $this->sync($channel);
        $this->assertNull($channel->last_error);
        $this->assertSame([['111', 'Mug', 7, true], ['222/TEE-S', 'Tee · S', 4, true], ['222/#i2', 'Tee · M', 1, false]],
            Listing::query()->orderBy('id')->get()->map(fn ($l) => [$l->external_id, $l->title, $l->quantity, $l->item_id !== null])->all());
        $pages = array_map(fn ($r) => $r['variables']['input']['pagination'], $this->asked('graphql'));
        $this->assertSame([['maxPageSize' => 100], ['pageCursor' => 'next|page', 'pageIndex' => 1]], $pages);
        $this->assertSame([['EBAY_US', 'EBAY_GB'], false, true], [$channel->setting('markets'), $channel->setting('keeps_sold_out'), $channel->losesSoldOut()]);

        // At one of the two countries a sold-out listing would end for good, so it cannot start before that is changed.
        $this->actingAs($this->owner);
        $url = '/inventory/channels/'.$channel->id;
        $this->get($url)->assertOk()->assertSee('eBay ends your listings when they are sold out')->assertSee('Sign in at eBay again')->assertDontSee('Change the keys');
        $this->post($url.'/start', ['side' => 'ours'])->assertSessionHasErrors('side');
        $this->assertSame('review', $channel->refresh()->status);
        $this->post($url.'/keep-sold-out')->assertSessionHasNoErrors();
        $this->assertSame([['EBAY_US' => true, 'EBAY_GB' => true], true], [$kept, $channel->refresh()->setting('keeps_sold_out')]);
        $this->get($url)->assertOk()->assertDontSee('eBay ends your listings');
        $this->post($url.'/start', ['side' => 'ours'])->assertSessionHasNoErrors();

        // One listing is found by its number, a variation by its SKU alone. Both numbers go in one question.
        $this->sync($channel->refresh());
        $sent = collect($this->asked('graphql'))->last(fn ($r) => str_contains($r['query'], 'mutation'));
        $this->assertSame([['listingItemIdentifier' => ['listingId' => '111'], 'availableQuantity' => 10], ['listingItemIdentifier' => ['sku' => 'TEE-S'], 'availableQuantity' => 4]], $sent['variables']['input']['inventory']);
        $this->assertStringNotContainsString('TEE-S', $sent['query']);
        $this->assertSame([10, null], [Listing::query()->where('item_id', $mug->id)->sole()->quantity, Listing::query()->where('item_id', $mug->id)->sole()->error]);
    }

    public function test_ebay_never_gets_a_zero_that_would_end_a_listing(): void
    {
        $this->marketplaceApp('ebay');
        $channel = $this->channel('ebay', ['orders_checked_at' => now(), 'settings' => ['account' => 'U1', 'markets' => ['EBAY_US'], 'keeps_sold_out' => false]]);
        $this->listing($channel, 'GONE', $this->item('GONE', 0), 1, ['external_id' => '1']);
        $this->listing($channel, 'FULL', $this->item('FULL', 3), 1, ['external_id' => '2']);
        $this->answers($this->ebay());
        $this->sync($channel);
        $this->assertCount(1, $this->asked('graphql'));
        $this->assertSame([['listingItemIdentifier' => ['listingId' => '2'], 'availableQuantity' => 3]], $this->asked('graphql')[0]['variables']['input']['inventory']);
        $gone = Listing::query()->where('sku', 'GONE')->sole();
        $this->assertSame(1, $gone->quantity);
        $this->assertStringContainsString('out-of-stock setting', $gone->error);
        // With the setting on it goes out at once.
        $this->actingAs($this->owner)->post('/inventory/channels/'.$channel->id.'/keep-sold-out')->assertSessionHasNoErrors();
        $this->sync($channel->refresh());
        $this->assertSame([0, null], [$gone->refresh()->quantity, $gone->error]);
    }

    public function test_ebay_says_no_to_some_and_listings_of_other_programs_go_their_own_way(): void
    {
        $this->marketplaceApp('ebay');
        $channel = $this->channel('ebay', ['orders_checked_at' => now()]);
        foreach (['A', 'B', 'C', 'D', 'E'] as $i => $sku) {
            $this->listing($channel, $sku, $this->item($sku, 5), 1, ['external_id' => (string) (100 + $i)]);
        }
        $this->answers([
            'GET https://api.ebay.com/sell/inventory/v1/offer?sku=C' => ['offers' => [['offerId' => 'O1', 'status' => 'PUBLISHED'], ['offerId' => 'O2', 'status' => 'UNPUBLISHED']]],
            'GET https://api.ebay.com/sell/inventory/v1/offer?sku=E' => Http::response(['errors' => [['message' => 'Offer not found']]], 404),
            'POST https://api.ebay.com/sell/inventory/v1/bulk_update_price_quantity' => ['responses' => [['statusCode' => 200, 'offerId' => 'O1']]],
            'graphql' => function (Request $r) {
                $ids = array_column(array_column($r['variables']['input']['inventory'], 'listingItemIdentifier'), 'listingId');
                // One listing of another program spoils the whole question.
                if (in_array('104', $ids, true)) {
                    return ['data' => null, 'errors' => [['message' => 'LSTNG_INVENTORY_LISTINGS_NOT_EDITABLE: use the Inventory API']]];
                }

                return ['data' => ['bulkUpdateInventory' => ['errorCode' => 'PARTIAL', 'successes' => array_map(fn ($id) => ['listingItemIdentifier' => ['listingId' => $id, 'sku' => null]], array_values(array_diff($ids, ['101', '102']))),
                    'failures' => array_map(fn ($id) => ['listingItemIdentifier' => ['listingId' => $id, 'sku' => null], 'violations' => [['violationCode' => $id === '101' ? 'LIMIT' : 'LSTNG_INVENTORY_LISTINGS_NOT_EDITABLE', 'violationDescription' => 'Too many changes today']]], array_values(array_intersect($ids, ['101', '102'])))]]];
            },
        ] + $this->ebay());
        $this->sync($channel);
        $this->assertSame(['A' => null, 'B' => 'Too many changes today', 'C' => null, 'D' => null, 'E' => 'eBay refused the request (error 404): Offer not found.'], Listing::query()->orderBy('id')->pluck('error', 'sku')->all());
        $this->assertSame(['sku' => 'C', 'shipToLocationAvailability' => ['quantity' => 5], 'offers' => [['offerId' => 'O1', 'availableQuantity' => 5]]], $this->asked('bulk_update_price_quantity')[0]['requests'][0]);
        $this->assertSame('active', $channel->refresh()->status);
    }

    public function test_ebay_sends_one_question_again_alone_when_it_was_refused_together(): void
    {
        $this->marketplaceApp('ebay');
        $channel = $this->channel('ebay', ['orders_checked_at' => now()]);
        foreach (['A', 'B'] as $i => $sku) {
            $this->listing($channel, $sku, $this->item($sku, 5), 1, ['external_id' => (string) (100 + $i)]);
        }
        // Two variations share a SKU but follow different products: eBay could only set one number for both.
        $this->listing($channel, 'X', $this->item('X1', 2), 1, ['external_id' => '9/X', 'meta' => ['variation' => true]]);
        $this->listing($channel, 'X', $this->item('X2', 3), 1, ['external_id' => '8/X', 'meta' => ['variation' => true]]);
        $this->listing($channel, '', $this->item('N', 3), 1, ['external_id' => '8/#i', 'meta' => ['variation' => true]]);
        $this->answers(['graphql' => function (Request $r) {
            $all = $r['variables']['input']['inventory'];
            if (count($all) > 1 || ($all[0]['listingItemIdentifier']['listingId'] ?? '') === '101') {
                return ['data' => ['bulkUpdateInventory' => null], 'errors' => [['message' => 'Listing 101 is not valid']]];
            }

            return ['data' => ['bulkUpdateInventory' => ['successes' => [['listingItemIdentifier' => $all[0]['listingItemIdentifier']]]]]];
        }] + $this->ebay());
        $this->sync($channel);
        $errors = Listing::query()->orderBy('id')->pluck('error')->all();
        $this->assertNull($errors[0]);
        $this->assertSame('eBay refused the request: Listing 101 is not valid', $errors[1]);
        $this->assertNull($errors[2]);
        $this->assertStringContainsString('share the SKU X', $errors[3]);
        $this->assertStringContainsString('has no SKU at eBay', $errors[4]);
    }

    public function test_ebay_orders_come_off_the_stock(): void
    {
        $this->marketplaceApp('ebay');
        $tee = $this->item('TEE-S', 10);
        $channel = $this->channel('ebay');
        $this->listing($channel, 'TEE-S', $tee, 10, ['external_id' => '222/TEE-S', 'meta' => ['variation' => true]]);
        $order = fn (string $id, int $quantity, array $over = []) => $over + ['orderId' => $id, 'creationDate' => '2027-01-04T05:00:00.000Z', 'orderFulfillmentStatus' => 'NOT_STARTED', 'orderPaymentStatus' => 'PAID', 'cancelStatus' => ['cancelState' => 'NONE_REQUESTED'],
            'buyer' => ['username' => 'somebody', 'buyerRegistrationAddress' => ['fullName' => 'Some Body']],
            'lineItems' => [['lineItemId' => $id.'-1', 'legacyItemId' => '222', 'legacyVariationId' => '9', 'sku' => 'TEE-S', 'title' => 'Tee', 'quantity' => $quantity, 'lineItemCost' => ['value' => (string) (12.5 * $quantity), 'currency' => 'GBP']]]];
        $first = [$order('11-1', 2), $order('11-2', 1, ['orderFulfillmentStatus' => 'FULFILLED']), $order('11-3', 4, ['cancelStatus' => ['cancelState' => 'CANCELED']])];
        $second = [$order('11-4', 1, ['orderPaymentStatus' => 'FULLY_REFUNDED']), $order('11-5', 1, ['orderPaymentStatus' => 'PENDING'])];
        $this->answers(['/sell/fulfillment/v1/order' => fn (Request $r) => str_contains($r->url(), 'offset=3') ? ['orders' => $second, 'total' => 5] : ['orders' => $first, 'total' => 5]] + $this->ebay());
        $this->sync($channel);
        $this->assertSame(['11-1' => 'open', '11-2' => 'shipped', '11-3' => 'cancelled', '11-4' => 'cancelled', '11-5' => 'open'], Order::query()->orderBy('number')->pluck('status', 'number')->all());
        $this->assertSame(6, $tee->refresh()->on_hand);
        $this->assertSame([['GBP'], [1250]], [Order::query()->distinct()->pluck('currency')->all(), OrderLine::query()->distinct()->pluck('unit_price_minor')->all()]);
        $this->assertStringContainsString('filter=lastmodifieddate%3A%5B2027-01-03T06%3A00%3A00.000Z..%5D', $this->asked('fulfillment')[0]->url());
        // Nothing about the buyer is kept, and the number left goes back.
        $this->assertStringNotContainsString('Body', json_encode([Order::query()->get(), OrderLine::query()->get()]));
        $this->assertSame(6, $this->asked('graphql')[0]['variables']['input']['inventory'][0]['availableQuantity']);
        $this->assertHistoryAddsUp();
    }

    public function test_a_sold_out_listing_that_ebay_hides_is_kept(): void
    {
        $this->marketplaceApp('ebay');
        $channel = $this->channel('ebay', ['orders_checked_at' => now(), 'listings_read_at' => now()->subDays(2)]);
        $hidden = $this->listing($channel, 'A', $this->item('A', 0), 0, ['external_id' => '1', 'sent_at' => now()->subDays(10)]);
        $ended = $this->listing($channel, 'B', $this->item('B', 0), 0, ['external_id' => '2', 'sent_at' => now()->subDays(91)]);
        $other = $this->listing($channel, 'C', $this->item('C', 2), 2, ['external_id' => '3']);
        Listing::query()->toBase()->update(['updated_at' => now()->subDays(3)]);
        $this->answers($this->ebay());
        $this->sync($channel);
        $this->assertSame([null, true, true], [$hidden->refresh()->gone_at, $ended->refresh()->gone_at !== null, $other->refresh()->gone_at !== null]);
        $this->assertSame([0, 'A'], [$hidden->quantity, $hidden->sku]);
    }

    // ---- Whose fault is it? -------------------------------------------------------------------

    public function test_a_permission_that_ended_is_the_sellers_to_renew_and_wrong_app_keys_are_ours(): void
    {
        $this->marketplaceApp('ebay');
        $channel = $this->channel('ebay', ['orders_checked_at' => now()->subHour()]);
        $answer = Http::response(['error' => 'invalid_client', 'error_description' => 'client authentication failed'], 401);
        $this->answers(['oauth2/token' => function () use (&$answer) {
            return $answer;
        }] + $this->ebay());
        $channel = $this->sync($channel);
        $this->assertSame('active', $channel->status);
        $this->assertStringContainsString('That is ours to fix', $channel->last_error);
        $this->assertTrue(app(MarketplaceApps::class)->wasRefused('ebay'));
        // Fixed: it goes on by itself, and the owner's warning is gone.
        $this->travel(2)->minutes();
        $answer = Http::response(['access_token' => 't', 'expires_in' => 7200]);
        $this->assertNull($this->sync($channel)->last_error);
        $this->assertFalse(app(MarketplaceApps::class)->wasRefused('ebay'));
        // The seller took the permission back.
        $this->travel(3)->hours();
        $answer = Http::response(['error' => 'invalid_grant', 'error_description' => 'the provided authorization refresh token is invalid'], 400);
        $channel = $this->sync($channel);
        $this->assertSame(['problem', 'eBay does not let us in any more. Sign in again.'], [$channel->status, $channel->last_error]);
        $this->actingAs($this->owner)->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Sign in again');
        // Without our app nothing breaks either: it waits.
        $channel->update(['status' => Channel::ACTIVE, 'next_try_at' => null]);
        app(MarketplaceApps::class)->remove('ebay', $this->owner->id);
        $channel = $this->sync($channel);
        $this->assertSame('active', $channel->status);
        $this->assertStringContainsString('not set up here at the moment', $channel->last_error);
    }

    public function test_deleted_app_keys_stop_everything_at_once(): void
    {
        foreach (['ebay', 'etsy', 'walmart'] as $kind) {
            $this->marketplaceApp($kind);
            // What the marketplace gave us before would still work for an hour.
            $channel = $this->channel($kind, ['orders_checked_at' => now()->subHour(), 'access_token' => 'still-good', 'token_expires_at' => now()->addHour()]);
            app(MarketplaceApps::class)->remove($kind, $this->owner->id);
            $this->answers([]);
            $channel = $this->sync($channel);
            $this->assertSame(['active', []], [$channel->status, $this->asked('')], $kind);
            $this->assertStringContainsString('not set up here at the moment', $channel->last_error);
            $this->assertTrue($channel->next_try_at->isFuture());
        }
    }

    public function test_one_that_works_by_file_is_never_asked(): void
    {
        $this->marketplaceApp('ebay');
        $file = $this->channel('ebay', ['settings' => null, 'credentials' => null]);
        $this->assertSame([true, false], [$file->isByFile(), $file->isSignedIn()]);
        $sync = app(\App\Services\Inventory\ChannelSync::class);
        $this->assertFalse($sync->queue($file->id));
        $this->assertSame(0, $sync->queueDue());
        $this->sync($file);
        Http::assertNothingSent();
        $this->assertTrue($sync->queue($this->channel('ebay')->id));
    }

    // ---- Etsy ---------------------------------------------------------------------------------

    private function etsyListing(int $id, string $state, array $products, array $on = []): array
    {
        return ['listing_id' => $id, 'title' => 'Ring '.$id, 'state' => $state, 'listing_type' => 'physical', 'inventory' => $on + ['price_on_property' => [], 'quantity_on_property' => [], 'sku_on_property' => [], 'readiness_state_on_property' => [],
            'products' => array_map(static fn (array $p, int $i): array => ['product_id' => $id * 10 + $i, 'sku' => $p[0], 'is_deleted' => false,
                'offerings' => [['offering_id' => $i, 'quantity' => $p[1], 'is_enabled' => true, 'is_deleted' => false, 'price' => ['amount' => 1250, 'divisor' => 100, 'currency_code' => 'USD'], 'readiness_state_id' => 5]],
                'property_values' => isset($p[2]) ? [['property_id' => 200, 'property_name' => 'Color', 'scale_id' => null, 'scale_name' => null, 'value_ids' => [$p[2]], 'values' => ['C'.$p[2]]]] : []], $products, array_keys($products))]];
    }

    private function etsy(array $over = []): array
    {
        $turn = 0;

        return $over + [
            'POST https://api.etsy.com/v3/public/oauth/token' => function () use (&$turn) {
                return ['access_token' => '77.token'.++$turn, 'expires_in' => 3600, 'refresh_token' => '77.refresh'.$turn];
            },
            '/receipts' => ['count' => 0, 'results' => []],
        ];
    }

    public function test_etsy_reads_what_is_for_sale_and_keeps_each_new_refresh_token(): void
    {
        $this->marketplaceApp('etsy');
        foreach (['RING' => 5, 'RED' => 2, 'PAUSED' => 1] as $sku => $quantity) {
            $this->item($sku, $quantity);
        }
        $channel = $this->channel('etsy', ['listings_read_at' => null, 'status' => Channel::REVIEW]);
        $this->listing($channel, 'PAUSED', null, 0, ['external_id' => '5', 'meta' => ['paused' => true]]);
        $this->answers([
            'state=active' => ['count' => 3, 'results' => [$this->etsyListing(1, 'active', [['RING', 4]]), $this->etsyListing(2, 'active', [['RED', 2, 11], ['', 9, 12], ['RED', 2, 13]]), ['listing_id' => 3, 'title' => 'Pattern', 'listing_type' => 'download'] + $this->etsyListing(3, 'active', [['PDF', 999]])]],
            'state=sold_out' => ['count' => 1, 'results' => [$this->etsyListing(4, 'sold_out', [['OLD', 1]])]],
            'state=inactive' => ['count' => 2, 'results' => [$this->etsyListing(5, 'inactive', [['PAUSED', 1]]), $this->etsyListing(6, 'inactive', [['DRAFT', 1]])]],
        ] + $this->etsy());
        $channel = $this->sync($channel);
        $this->assertNull($channel->last_error);
        $this->assertSame([['5', 0], ['1', 4], ['2/RED', 2], ['2/#12', 9], ['4', 0]], Listing::query()->live()->orderBy('id')->get()->map(fn ($l) => [$l->external_id, $l->quantity])->all());
        $this->assertSame(['paused' => true], Listing::query()->where('external_id', '5')->sole()->meta);
        $this->assertSame(['etsy-app-id:etsyAppSecret'], $this->asked('state=active')[0]->header('x-api-key'));
        $this->assertSame('77.refresh1', $channel->credentials['refresh_token']);
        $this->assertSame(['refresh_token', 'etsy-app-id', 'etsy-refresh'], [$this->asked('oauth/token')[0]['grant_type'], $this->asked('oauth/token')[0]['client_id'], $this->asked('oauth/token')[0]['refresh_token']]);
        $this->travel(25)->hours();
        $this->sync($channel);
        $this->assertSame(['77.refresh1', '77.refresh2'], [$this->asked('oauth/token')[1]['refresh_token'], $channel->refresh()->credentials['refresh_token']]);
    }

    public function test_etsy_gets_the_whole_table_back_with_only_the_numbers_changed(): void
    {
        $this->marketplaceApp('etsy');
        $channel = $this->channel('etsy', ['orders_checked_at' => now()]);
        $this->listing($channel, 'RED', $this->item('RED', 6), 2, ['external_id' => '2/RED']);
        $this->listing($channel, 'BLUE', $this->item('BLUE', 3), 3, ['external_id' => '2/BLUE']);
        $this->answers([
            'GET https://api.etsy.com/v3/application/listings/2?includes=Inventory' => $this->etsyListing(2, 'active', [['RED', 2, 11], ['BLUE', 3, 12]], ['sku_on_property' => [200]]),
            'PUT https://api.etsy.com/v3/application/listings/2/inventory' => [],
        ] + $this->etsy());
        $this->sync($channel);
        $put = $this->asked('PUT ')[0]->data();
        $this->assertSame([[6, 3], [200], [200]], [array_map(fn ($p) => $p['offerings'][0]['quantity'], $put['products']), $put['quantity_on_property'], $put['sku_on_property']]);
        $this->assertSame(['sku' => 'RED', 'property_values' => [['property_id' => 200, 'property_name' => 'Color', 'scale_id' => null, 'value_ids' => [11], 'values' => ['C11']]],
            'offerings' => [['price' => 12.5, 'quantity' => 6, 'is_enabled' => true, 'readiness_state_id' => 5]]], $put['products'][0]);
        $this->assertSame([6, null], [Listing::query()->where('sku', 'RED')->sole()->quantity, Listing::query()->where('sku', 'RED')->sole()->error]);
        $this->assertSame([], $this->asked('PATCH'));
    }

    public function test_etsy_takes_a_sold_out_listing_off_sale_and_puts_it_back(): void
    {
        $this->marketplaceApp('etsy');
        $red = $this->item('RED', 0);
        $blue = $this->item('BLUE', 0);
        $channel = $this->channel('etsy', ['orders_checked_at' => now()->addDay()]);
        $this->listing($channel, 'RED', $red, 2, ['external_id' => '2/RED']);
        $this->listing($channel, 'BLUE', $blue, 1, ['external_id' => '2/BLUE']);
        $state = 'active';
        $this->answers([
            'PATCH https://api.etsy.com/v3/application/shops/77/listings/2' => function (Request $r) use (&$state) {
                $state = $r['state'];

                return [];
            },
            'PUT https://api.etsy.com/v3/application/listings/2/inventory' => [],
            'GET https://api.etsy.com/v3/application/listings/2?' => function () use (&$state) {
                return $this->etsyListing(2, $state, [['RED', 2, 11], ['BLUE', 1, 12]]);
            },
        ] + $this->etsy());
        $this->sync($channel);
        // Etsy takes no 0 for a whole listing, so its numbers stay and it is off sale.
        $this->assertSame(['inactive', 0], [$state, count($this->asked('PUT '))]);
        $this->assertSame([0, 0], Listing::query()->orderBy('id')->pluck('quantity')->all());
        $this->assertSame([true, true], Listing::query()->orderBy('id')->get()->map(fn ($l) => $l->meta['paused'])->all());
        // Only the red one is back. The old number of the blue one at Etsy is not for sale again.
        $this->book->setTo($red->id, 4);
        $this->sync($channel->refresh());
        $this->assertSame('active', $state);
        $this->assertSame([[4, 0], [200]], [array_map(fn ($p) => $p['offerings'][0]['quantity'], $this->asked('PUT ')[0]['products']), $this->asked('PUT ')[0]['quantity_on_property']]);
        $this->assertSame([[], []], Listing::query()->orderBy('id')->get()->map(fn ($l) => $l->meta)->all());
        // One that sold out at Etsy itself is renewed there, by the seller: Etsy takes a fee for it.
        $state = 'sold_out';
        $this->book->setTo($red->id, 9);
        $before = count($this->asked('PATCH')) + count($this->asked('PUT '));
        $this->sync($channel->refresh());
        $this->assertSame($before, count($this->asked('PATCH')) + count($this->asked('PUT ')));
        $this->assertStringContainsString('Renew it there', Listing::query()->where('sku', 'RED')->sole()->error);
    }

    public function test_etsy_orders_come_off_the_stock(): void
    {
        $this->marketplaceApp('etsy');
        $ring = $this->item('RING', 10);
        $vase = $this->item('VASE', 10);
        $channel = $this->channel('etsy');
        $this->listing($channel, 'RING', $ring, 10, ['external_id' => '1']);
        $this->listing($channel, '', $vase, 10, ['external_id' => '2/#12']);
        $order = fn (int $id, string $status, array $over = [], array $line = []) => $over + ['receipt_id' => $id, 'status' => $status, 'is_paid' => true, 'is_shipped' => false, 'name' => 'Some Body', 'created_timestamp' => strtotime('2027-01-04T05:00:00Z'),
            'transactions' => [$line + ['transaction_id' => $id * 10, 'listing_id' => 1, 'sku' => 'RING', 'title' => 'Ring', 'quantity' => 2, 'price' => ['amount' => 999, 'divisor' => 100, 'currency_code' => 'EUR'], 'variations' => []]]];
        $this->answers(['/receipts' => ['count' => 6, 'results' => [$order(1, 'Paid'), $order(2, 'Completed', ['is_shipped' => true]), $order(3, 'Canceled'), $order(4, 'Payment Processing', ['is_paid' => false]),
            $order(5, 'Paid', [], ['listing_id' => 2, 'sku' => '', 'quantity' => 1, 'variations' => [['property_id' => 200, 'value_id' => 12]]]), $order(6, 'Paid', [], ['is_digital' => true])]],
            'GET https://api.etsy.com/v3/application/listings/1?' => $this->etsyListing(1, 'active', [['RING', 6]]), 'GET https://api.etsy.com/v3/application/listings/2?' => $this->etsyListing(2, 'active', [['', 9, 12], ['', 1, 13]]), 'PUT ' => []] + $this->etsy());
        $this->sync($channel);
        $this->assertSame(['1' => 'open', '2' => 'shipped', '3' => 'cancelled', '4' => 'waiting', '5' => 'open'], Order::query()->orderBy('number')->pluck('status', 'number')->all());
        $this->assertSame(9, $vase->refresh()->on_hand);
        $this->assertSame([999, 'EUR'], [(int) OrderLine::query()->first()->unit_price_minor, Order::query()->first()->currency]);
        $this->assertStringContainsString('min_last_modified='.strtotime('2027-01-03T06:00:00Z'), $this->asked('/receipts')[0]->url());
        $this->assertHistoryAddsUp();
        $this->assertSame(6, $ring->refresh()->on_hand);
    }

    public function test_the_owners_warning_about_etsy_ends_with_the_first_good_answer(): void
    {
        $this->marketplaceApp('etsy');
        // The token still works for an hour, so nothing is renewed in between.
        $channel = $this->channel('etsy', ['orders_checked_at' => now()->subHour(), 'access_token' => '77.token', 'token_expires_at' => now()->addHour()]);
        $answer = Http::response(['error' => 'Invalid API key: should be in the format keystring:shared_secret.'], 403);
        $this->answers(['/receipts' => function () use (&$answer) {
            return $answer;
        }] + $this->etsy());
        $channel = $this->sync($channel);
        $this->assertSame(['active', true], [$channel->status, app(MarketplaceApps::class)->wasRefused('etsy')]);
        $this->assertStringContainsString('That is ours to fix', $channel->last_error);
        $this->travel(2)->minutes();
        $answer = Http::response(['count' => 0, 'results' => []]);
        $this->assertNull($this->sync($channel)->last_error);
        $this->assertSame([false, []], [app(MarketplaceApps::class)->wasRefused('etsy'), $this->asked('oauth/token')]);
    }

    // ---- Walmart ------------------------------------------------------------------------------

    private function walmart(array $over = []): array
    {
        return $over + [
            'POST https://marketplace.walmartapis.com/v3/token' => ['access_token' => 'wm', 'expires_in' => 900],
            '/v3/orders' => ['list' => ['meta' => ['totalCount' => 0], 'elements' => ['order' => []]]],
        ];
    }

    private function node(string $place, int $free, int $reserved = 0): array
    {
        return ['shipNode' => $place, 'inputQty' => ['unit' => 'EACH', 'amount' => $free + $reserved], 'availToSellQty' => ['unit' => 'EACH', 'amount' => $free], 'reservedQty' => ['unit' => 'EACH', 'amount' => $reserved]];
    }

    public function test_walmart_puts_names_and_numbers_together_and_leaves_its_own_stock_alone(): void
    {
        $this->marketplaceApp('walmart');
        foreach (['A', 'B', 'WFS'] as $sku) {
            $this->item($sku, 5);
        }
        $channel = $this->channel('walmart', ['listings_read_at' => null, 'status' => Channel::REVIEW]);
        $this->answers([
            'GET https://marketplace.walmartapis.com/v3/items?' => fn (Request $r) => str_contains($r->url(), 'nextCursor=%2A') ? ['ItemResponse' => [['sku' => 'A', 'productName' => 'Lamp'], ['sku' => 'B', 'productName' => 'Cup']], 'nextCursor' => 'n2', 'totalItems' => 3]
                : ['ItemResponse' => [['sku' => 'WFS', 'productName' => 'Box']]],
            'GET https://marketplace.walmartapis.com/v3/fulfillment/inventory' => ['payload' => ['inventory' => [['sku' => 'WFS', 'shipNodes' => []]]]],
            'GET https://marketplace.walmartapis.com/v3/inventories?' => ['meta' => ['totalCount' => 4], 'elements' => ['inventories' => [['sku' => 'A', 'nodes' => [$this->node('W2', 6), $this->node('W1', 3, 2)]], ['sku' => 'WFS', 'nodes' => []], ['sku' => 'ENDED', 'nodes' => [$this->node('W1', 1)]]]]],
        ] + $this->walmart());
        $channel = $this->sync($channel);
        $this->assertNull($channel->last_error);
        $this->assertSame([['A', 'Lamp', 3, false], ['B', 'Cup', null, false], ['WFS', 'Box', null, true]], Listing::query()->live()->orderBy('id')->get()->map(fn ($l) => [$l->external_id, $l->title, $l->quantity, $l->fulfilled_by_channel])->all());
        $this->assertSame(1, $channel->setting('elsewhere'));
        $this->assertSame([['10001'], ['Walmart Marketplace'], ['wm']], [$this->asked('/v3/token')[0]->header('WM_PARTNER.ID'), $this->asked('/v3/items')[0]->header('WM_SVC.NAME'), $this->asked('/v3/items')[0]->header('WM_SEC.ACCESS_TOKEN')]);
        $this->assertNotSame($this->asked('/v3/items')[0]->header('WM_QOS.CORRELATION_ID'), $this->asked('/v3/items')[1]->header('WM_QOS.CORRELATION_ID'));
        $this->actingAs($this->owner)->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('also has stock at another Walmart warehouse')->assertSee('stock at Dallas');

        // Most sellers are not part of WFS. That is no reason to stop, and an ended item stays gone.
        $this->travel(25)->hours();
        $this->answers(['/v3/items?' => ['ItemResponse' => [['sku' => 'A', 'productName' => 'Lamp']]], '/v3/fulfillment/inventory' => Http::response(['errors' => [['description' => 'Not a WFS seller']]], 403),
            '/v3/inventories?' => ['meta' => [], 'elements' => ['inventories' => [['sku' => 'A', 'nodes' => [$this->node('W1', 4)]], ['sku' => 'B', 'nodes' => [$this->node('W1', 9)]]]]]] + $this->walmart());
        $channel->update(['settings' => ['reading' => ['cursor' => null, 'at' => now()->toIso8601String()]] + $channel->settings]);
        $channel = $this->sync($channel);
        $this->assertSame([null, 'review', 0], [$channel->last_error, $channel->status, $channel->setting('elsewhere')]);
        $this->assertSame(['A'], Listing::query()->live()->pluck('sku')->all());
    }

    public function test_walmart_numbers_include_the_pieces_that_wait_to_be_shipped(): void
    {
        $this->marketplaceApp('walmart');
        $channel = $this->channel('walmart', ['orders_checked_at' => now()]);
        $this->listing($channel, 'A & B', $this->item('A & B', 7), 3);
        $this->listing($channel, 'NEW', $this->item('NEW', 2), null);
        $this->listing($channel, 'BAD', $this->item('BAD', 2), 1);
        $this->answers([
            'GET https://marketplace.walmartapis.com/v3/inventories/A%20%26%20B?shipNode=W1' => ['sku' => 'A & B', 'nodes' => [$this->node('W1', 3, 2)]],
            'GET https://marketplace.walmartapis.com/v3/inventories/' => Http::response(['errors' => [['description' => 'No inventory']]], 404),
            'PUT https://marketplace.walmartapis.com/v3/inventory?sku=BAD' => Http::response(['errors' => [['description' => 'Item is retired']]], 400),
            'PUT https://marketplace.walmartapis.com/v3/inventory?' => ['sku' => 'x'],
        ] + $this->walmart());
        $this->sync($channel);
        $puts = $this->asked('PUT ');
        $this->assertSame('https://marketplace.walmartapis.com/v3/inventory?sku=A%20%26%20B&shipNode=W1', $puts[0]->url());
        $this->assertSame([['sku' => 'A & B', 'quantity' => ['unit' => 'EACH', 'amount' => 9]], ['sku' => 'NEW', 'quantity' => ['unit' => 'EACH', 'amount' => 2]]], [$puts[0]->data(), $puts[1]->data()]);
        // What the shopper sees is our number, without those two.
        $this->assertSame([[7, null], [2, null], [1, 'Walmart refused the request (error 400): Item is retired.']], Listing::query()->orderBy('id')->get()->map(fn ($l) => [$l->quantity, $l->error])->all());
    }

    public function test_walmart_orders_come_off_the_stock(): void
    {
        $this->marketplaceApp('walmart');
        $lamp = $this->item('A', 20);
        $channel = $this->channel('walmart');
        $this->listing($channel, 'A', $lamp, 20);
        $line = fn (string $number, int $quantity, array $states) => ['lineNumber' => $number, 'item' => ['productName' => 'Lamp', 'sku' => 'A'], 'charges' => ['charge' => [['chargeType' => 'SHIPPING', 'chargeAmount' => ['currency' => 'USD', 'amount' => 5]], ['chargeType' => 'PRODUCT', 'chargeAmount' => ['currency' => 'USD', 'amount' => 29.97]]]],
            'orderLineQuantity' => ['unitOfMeasurement' => 'EACH', 'amount' => (string) $quantity], 'orderLineStatuses' => ['orderLineStatus' => array_map(fn ($s) => ['status' => $s[0], 'statusQuantity' => ['unitOfMeasurement' => 'EACH', 'amount' => (string) $s[1]]], $states)]];
        $order = fn (string $id, mixed $lines) => ['purchaseOrderId' => $id, 'customerOrderId' => 'C'.$id, 'customerEmailId' => 'body@example.test', 'orderDate' => strtotime('2027-01-04T05:00:00Z') * 1000, 'orderLines' => ['orderLine' => $lines]];
        $this->answers(['/v3/orders?limit=200&page=2' => ['list' => ['meta' => [], 'elements' => ['order' => $order('P4', $line('1', 1, [['Refund', 1]]))]]],
            '/v3/orders?' => ['list' => ['meta' => ['totalCount' => 4, 'nextCursor' => '?limit=200&page=2'], 'elements' => ['order' => [
                $order('P1', [$line('1', 3, [['Created', 3]]), $line('2', 2, [['Acknowledged', 1], ['Cancelled', 1]])]), $order('P2', $line('1', 1, [['Shipped', 1]])), $order('P3', [$line('1', 5, [['Cancelled', 5]])])]]]],
            'GET https://marketplace.walmartapis.com/v3/inventories/A' => ['nodes' => [$this->node('W1', 15, 4)]], 'PUT ' => []] + $this->walmart());
        $this->sync($channel);
        $this->assertSame(['P1' => 'open', 'P2' => 'shipped', 'P3' => 'cancelled', 'P4' => 'returned'], Order::query()->orderBy('number')->pluck('status', 'number')->all());
        $this->assertSame([2997, 'USD'], [(int) OrderLine::query()->first()->unit_price_minor, Order::query()->first()->currency]);
        $this->assertStringNotContainsString('example.test', json_encode([Order::query()->get(), OrderLine::query()->get()]));
        $first = $this->asked('/v3/orders?')[0]->url();
        $this->assertStringContainsString('lastModifiedStartDate=2027-01-03T06%3A00%3A00Z', $first);
        $this->assertStringContainsString('createdStartDate=2026-07-09', $first);
        $left = $lamp->refresh()->on_hand;
        $this->assertSame($left + 4, $this->asked('PUT ')[0]['quantity']['amount']);
        $this->assertHistoryAddsUp();
        // 3 open, 1 of 2 after a cancellation, 1 shipped; a returned piece is not put back by itself.
        $this->assertSame(14, $left);
    }
}

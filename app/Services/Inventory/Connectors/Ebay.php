<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * eBay: listings and stock through the GraphQL Listing API (the Trading API loses these calls on 30 June 2027), orders
 * through the Fulfillment API. Only fixed-price listings; each may be changed 250 times a day.
 */
final class Ebay extends SignInConnector
{
    private const SCOPE = 'https://api.ebay.com/oauth/api_scope';

    /** sell.inventory: for listings another program made through the Inventory API. sell.account: the out-of-stock setting. */
    private const SCOPES = ['sell.listing', 'sell.inventory', 'sell.fulfillment.readonly', 'sell.account', 'commerce.identity.readonly'];

    private const CURRENCIES = ['EBAY_US' => 'USD', 'EBAY_MOTORS_US' => 'USD', 'EBAY_GB' => 'GBP', 'EBAY_AU' => 'AUD', 'EBAY_CA' => 'CAD', 'EBAY_CAFR' => 'CAD', 'EBAY_CH' => 'CHF', 'EBAY_HK' => 'HKD',
        'EBAY_MY' => 'MYR', 'EBAY_PH' => 'PHP', 'EBAY_PL' => 'PLN', 'EBAY_SG' => 'SGD', 'EBAY_AT' => 'EUR', 'EBAY_BE' => 'EUR', 'EBAY_DE' => 'EUR', 'EBAY_ES' => 'EUR', 'EBAY_FR' => 'EUR', 'EBAY_IE' => 'EUR', 'EBAY_IT' => 'EUR', 'EBAY_NL' => 'EUR'];

    private const PAGE = 100;

    /** eBay shows at most so many pages of one list. */
    private const PAGES = 200;

    /** eBay takes up to four numbers in one go. */
    private const AT_ONCE = 4;

    private const HIDDEN_DAYS = 90;

    private const BY_INVENTORY_API = 'INVENTORY_LISTINGS_NOT_EDITABLE';

    private const LISTINGS = <<<'GQL'
        query ($input: SellerActiveListingSearchInput) { sellerListingSearch { activeListings(searchInput: $input) {
          ... on SellerListings {
            listings { listingId listing { __typename marketplace sellerProduct { title ebayGeneratedTitle }
              items { itemId sku itemSellerProduct { traits { name value } } itemTerms { availability { quantityAvailable } pricingTerms { fixedPrice { original { currency value } } } } } } }
            pagination { nextCursor }
          }
          ... on SellerListingSearchInvalidInput { errorCode displayableErrorMessage }
        } } }
        GQL;

    private const REVISE = <<<'GQL'
        mutation ($input: BulkUpdateInventoryInput!) { bulkUpdateInventory(input: $input) {
          ... on BulkUpdateInventorySuccess { successes { listingItemIdentifier { listingId sku } } }
          ... on BulkUpdateInventoryPartialFailure { errorCode successes { listingItemIdentifier { listingId sku } } failures { listingItemIdentifier { listingId sku } violations { violationCode violationDescription } } }
          ... on BulkUpdateInventoryFailure { errorCode errorMessage failures { listingItemIdentifier { listingId sku } violations { violationCode violationDescription } } }
        } }
        GQL;

    protected function kind(): string
    {
        return 'ebay';
    }

    protected function label(): string
    {
        return 'eBay';
    }

    // ---- Signing in ---------------------------------------------------------------------------

    /** eBay does not take our address but the name it gave it (RuName). It asks for the password each time, so the right account is chosen. */
    public function signInUrl(string $state, string $proof, string $back): string
    {
        $app = $this->app();

        return config('inventory.ebay.sign_in_url').'?'.http_build_query(['client_id' => $app['client_id'], 'redirect_uri' => $app['ru_name'], 'response_type' => 'code', 'state' => $state,
            'scope' => implode(' ', array_map(static fn (string $s): string => self::SCOPE.'/'.$s, self::SCOPES)), 'prompt' => 'login'], '', '&', PHP_QUERY_RFC3986);
    }

    public function access(array $answer, string $proof, string $back): array
    {
        $app = $this->app();
        $given = $this->tokens(fn (): Response => $this->tokenAddress($app, ['grant_type' => 'authorization_code', 'code' => (string) $answer['code'], 'redirect_uri' => $app['ru_name']]));

        return ['credentials' => ['refresh_token' => (string) $given->json('refresh_token')], 'token' => (string) $given->json('access_token'), 'seconds' => (int) $given->json('expires_in', 7200)];
    }

    public function tryApp(array $keys): void
    {
        $answer = $this->ask(function () use ($keys): Response {
            $answer = $this->tokenAddress($keys, ['grant_type' => 'client_credentials', 'scope' => self::SCOPE]);

            return $answer->status() === 400 || $answer->status() === 401 ? throw ConnectorFailed::refused('eBay does not know this App ID and Cert ID together. Copy both from the Production column.') : $answer;
        });
        if (! is_string($answer->json('access_token'))) {
            throw ConnectorFailed::refused('eBay did not accept this App ID and Cert ID.');
        }
    }

    protected function newToken(Channel $channel): array
    {
        $given = $this->tokens(fn (): Response => $this->tokenAddress($this->app(), ['grant_type' => 'refresh_token', 'refresh_token' => (string) ($channel->credentials['refresh_token'] ?? '')]));

        return [(string) $given->json('access_token'), (int) $given->json('expires_in', 7200)];
    }

    private function tokenAddress(array $app, array $form): Response
    {
        return $this->http()->withBasicAuth($app['client_id'], $app['client_secret'])->asForm()->post(config('inventory.ebay.api_url').'/identity/v1/oauth2/token', $form);
    }

    /** The key eBay signs its notices with (EbayNotices). @return array{key?: string, digest?: string} empty when eBay does not know it */
    public function noticeKey(string $id): array
    {
        $token = $this->tokens(fn (): Response => $this->tokenAddress($this->app(), ['grant_type' => 'client_credentials', 'scope' => self::SCOPE]))->json('access_token');
        try {
            return $this->ask(fn (): Response => $this->http()->withToken($token)->get(config('inventory.ebay.api_url').'/commerce/notification/v1/public_key/'.rawurlencode($id)))->json() ?? [];
        } catch (ConnectorFailed $e) {
            return $e->why === ConnectorFailed::REFUSED ? [] : throw $e;
        }
    }

    // ---- Listings -----------------------------------------------------------------------------

    public function check(Channel $channel): array
    {
        $user = $this->withToken($channel, fn (string $token): Response => $this->http()->withToken($token)->get(config('inventory.ebay.identity_url')));
        $id = (string) $user->json('userId');
        if ($id === '') {
            throw ConnectorFailed::refused('eBay did not say whose account this is. Try again.');
        }

        return ['name' => (string) ($user->json('username') ?: 'eBay'), 'account' => $id, 'settings' => ['currency' => self::CURRENCIES[$user->json('registrationMarketplaceId')] ?? 'USD']];
    }

    /** The cursor is "page|eBay's cursor". */
    public function listings(Channel $channel, ?string $cursor): array
    {
        [$page, $after] = $cursor === null ? [0, null] : explode('|', $cursor, 2);
        $found = $this->graph($channel, self::LISTINGS, ['input' => ['filters' => ['formatType' => 'FIXED_PRICE'], 'pagination' => $after === null ? ['maxPageSize' => self::PAGE] : ['pageCursor' => $after, 'pageIndex' => (int) $page]]])['sellerListingSearch']['activeListings'] ?? [];
        if (isset($found['errorCode'])) {
            throw ConnectorFailed::refused('eBay could not show your listings: '.Str::limit((string) ($found['displayableErrorMessage'] ?? $found['errorCode']), 160));
        }
        $rows = [];
        $markets = $cursor === null ? [] : $channel->setting('markets', []);
        foreach ($found['listings'] ?? [] as $row) {
            $listing = $row['listing'] ?? null;
            if (! $listing) {
                continue;
            }
            $markets[] = (string) ($listing['marketplace'] ?? '');
            $title = (string) (($listing['sellerProduct']['title'] ?? '') ?: ($listing['sellerProduct']['ebayGeneratedTitle'] ?? ''));
            $many = $listing['__typename'] === 'VariationListing' || count($listing['items'] ?? []) > 1;
            foreach ($listing['items'] ?? [] as $item) {
                $sku = (string) ($item['sku'] ?? '');
                $traits = implode(', ', array_column($item['itemSellerProduct']['traits'] ?? [], 'value'));
                $price = $item['itemTerms']['pricingTerms']['fixedPrice']['original'] ?? [];
                $rows[] = [
                    'external_id' => $row['listingId'].($many ? '/'.($sku !== '' ? $sku : '#'.$item['itemId']) : ''), 'sku' => $sku, 'title' => $title.($many && $traits !== '' ? ' · '.$traits : ''),
                    'quantity' => $item['itemTerms']['availability']['quantityAvailable'] ?? null, 'meta' => $many ? ['variation' => true] : [],
                    'price' => self::price($price['value'] ?? 0, $price['currency'] ?? self::CURRENCIES[$listing['marketplace'] ?? ''] ?? null),
                ];
            }
        }
        $next = $found['pagination']['nextCursor'] ?? null;
        $next = $next && (int) $page + 1 < self::PAGES ? ((int) $page + 1).'|'.$next : null;
        if ($next === null) {
            array_push($rows, ...$this->hidden($channel, array_column($rows, 'external_id')));
        }
        $markets = array_values(array_unique(array_filter($markets)));
        $channel->settings = ['markets' => $markets] + ($next === null ? ['keeps_sold_out' => $this->keepsSoldOut($channel, $markets)] : []) + ($channel->settings ?? []);

        return [$rows, $next];
    }

    /** A sold-out listing is hidden at eBay for up to 90 days and may be missing above. New stock brings it back, so we keep it. */
    private function hidden(Channel $channel, array $seen): array
    {
        $started = CarbonImmutable::parse($channel->setting('reading')['at'] ?? now());

        return Listing::query()->where('channel_id', $channel->id)->live()->where('quantity', 0)->where('sent_at', '>=', now()->subDays(self::HIDDEN_DAYS))->where('updated_at', '<', $started)->whereNotIn('external_id', $seen)->get()
            ->map(static fn (Listing $l): array => ['external_id' => $l->external_id, 'sku' => $l->sku, 'title' => $l->title, 'quantity' => 0, 'meta' => $l->meta ?? []])->all();
    }

    // ---- Stock --------------------------------------------------------------------------------

    public function batch(): int
    {
        return 5 * self::AT_ONCE;
    }

    public function send(Channel $channel, array $updates): array
    {
        $results = [];
        foreach ($updates as $i => [$listing, $quantity]) {
            if ($quantity === 0 && $channel->losesSoldOut()) {
                $results[$listing->id] = 'Sold out here. eBay would end this listing for good at 0, so it still shows its last number. Switch on eBay\'s out-of-stock setting (top of this page).';
                unset($updates[$i]);
            }
        }

        return $results + $this->update($channel, array_map(static fn (array $u): array => [$u[0], ['availableQuantity' => $u[1]]], $updates));
    }

    public function priceBatch(): int
    {
        return 5 * self::AT_ONCE;
    }

    /** In the money of the country the listing is in. */
    public function sendPrices(Channel $channel, array $updates): array
    {
        return $this->update($channel, array_map(static fn (array $u): array => [$u[0], ['fixedPrice' => $u[1] / 100], $u[2]], $updates));
    }

    /** @param array<int, array{0: Listing, 1: array<string, int|float>, 2?: string}> $updates listing, what is set, and the currency of a price */
    private function update(Channel $channel, array $updates): array
    {
        $results = [];
        $wanted = [];
        foreach ($updates as $update) {
            [$listing, $set] = $update;
            // eBay finds a variation by its SKU alone, and everything else by the number of the listing.
            $by = ($listing->meta['variation'] ?? false) ? ['sku' => $listing->sku] : ['listingId' => $listing->external_id];
            if (($by['sku'] ?? null) === '') {
                $results[$listing->id] = 'This variation has no SKU at eBay, so we cannot change it. Give it one there.';
                continue;
            }
            $key = key($by).':'.current($by);
            $wanted[$key] ??= ['by' => $by, 'set' => $set, 'currency' => $update[2] ?? '', 'sku' => $listing->sku, 'listings' => []];
            if ($wanted[$key]['set'] !== $set || $wanted[$key]['currency'] !== ($update[2] ?? '')) {
                $results[$listing->id] = isset($set['fixedPrice']) ? 'Two of your eBay listings share the SKU '.$listing->sku.' but need different prices. Give one of them another SKU there, or leave its price alone.'
                    : 'Two of your eBay listings share the SKU '.$listing->sku.' but follow different products here. Link both to the same one.';
                continue;
            }
            $wanted[$key]['listings'][] = $listing->id;
        }
        foreach (array_chunk($wanted, self::AT_ONCE, true) as $some) {
            foreach ($this->revise($channel, $some) as $key => $answer) {
                foreach ($wanted[$key]['listings'] as $id) {
                    $results[$id] = $answer;
                }
            }
        }

        return $results;
    }

    /** @return array<string, ?string> */
    private function revise(Channel $channel, array $wanted): array
    {
        try {
            $done = $this->graph($channel, self::REVISE, ['input' => ['inventory' => array_values(array_map(static fn (array $w): array => ['listingItemIdentifier' => $w['by']] + $w['set'], $wanted))]])['bulkUpdateInventory'] ?? [];
        } catch (ConnectorFailed $e) {
            if ($e->why !== ConnectorFailed::REFUSED) {
                throw $e;
            }
            if (count($wanted) > 1) {
                // One of them may spoil the others, so each is sent alone.
                return array_merge(...array_map(fn (string $key): array => $this->revise($channel, [$key => $wanted[$key]]), array_keys($wanted)));
            }

            return [array_key_first($wanted) => str_contains($e->getMessage(), self::BY_INVENTORY_API) ? $this->byInventoryApi($channel, current($wanted)) : $e->getMessage()];
        }
        $answers = [];
        foreach ($wanted as $key => $w) {
            $field = key($w['by']);
            $mine = static fn (array $row): bool => (string) ($row['listingItemIdentifier'][$field] ?? '') === (string) $w['by'][$field];
            $no = collect($done['failures'] ?? [])->first($mine);
            $codes = implode(' ', [$done['errorCode'] ?? '', ...array_column($no['violations'] ?? [], 'violationCode')]);
            $answers[$key] = match (true) {
                $no === null && collect($done['successes'] ?? [])->contains($mine) => null,
                str_contains($codes, self::BY_INVENTORY_API) => $this->byInventoryApi($channel, $w),
                default => Str::limit((string) ($no['violations'][0]['violationDescription'] ?? $done['errorMessage'] ?? 'eBay did not confirm this listing.'), 200),
            };
        }

        return $answers;
    }

    /** Listings another program made through eBay's Inventory API can only be changed there. */
    private function byInventoryApi(Channel $channel, array $wanted): ?string
    {
        if ($wanted['sku'] === '') {
            return 'eBay lets us change this listing only by its SKU, and it has none.';
        }
        $base = config('inventory.ebay.api_url').'/sell/inventory/v1';
        try {
            $offers = $this->withToken($channel, fn (string $token): Response => $this->http()->withToken($token)->get($base.'/offer', ['sku' => $wanted['sku']]))->json('offers') ?? [];
            $offers = array_values(array_filter($offers, static fn (array $o): bool => ($o['status'] ?? '') === 'PUBLISHED'));
            if ($offers === []) {
                return 'The program that made this listing keeps its stock and price. Change it there.';
            }
            $quantity = $wanted['set']['availableQuantity'] ?? null;
            $offer = $quantity === null ? ['price' => ['currency' => $wanted['currency'], 'value' => number_format($wanted['set']['fixedPrice'], 2, '.', '')]] : ['availableQuantity' => $quantity];
            if ($quantity === null) {
                // The same SKU can be on sale in several countries, each with its own money.
                $offers = array_values(array_filter($offers, static fn (array $o): bool => ($o['pricingSummary']['price']['currency'] ?? $wanted['currency']) === $wanted['currency']));
            }
            $answers = $this->withToken($channel, fn (string $token): Response => $this->http()->withToken($token)->asJson()->post($base.'/bulk_update_price_quantity', ['requests' => [[
                'sku' => $wanted['sku'], ...($quantity === null ? [] : ['shipToLocationAvailability' => ['quantity' => $quantity]]),
                'offers' => array_map(static fn (array $o): array => ['offerId' => $o['offerId']] + $offer, $offers),
            ]]]))->json('responses') ?? [];
        } catch (ConnectorFailed $e) {
            return $e->why === ConnectorFailed::REFUSED ? $e->getMessage() : throw $e;
        }
        $no = collect($answers)->first(static fn (array $a): bool => ($a['statusCode'] ?? 0) >= 300 || ($a['errors'] ?? []) !== []);

        return $answers !== [] && $no === null ? null : Str::limit((string) ($no['errors'][0]['message'] ?? 'eBay did not confirm this listing.'), 200);
    }

    // ---- "Out of stock" -----------------------------------------------------------------------

    /** Without this setting eBay ends a listing when its last piece is sold. It is asked for each country the seller lists in. @param list<string> $markets */
    private function keepsSoldOut(Channel $channel, array $markets): ?bool
    {
        $known = [];
        foreach ($this->places($markets) as $market) {
            try {
                $known[] = $this->preferences($channel, $market, fn ($http, string $address): Response => $http->get($address, ['fieldgroups' => 'OUT_OF_STOCK_CONTROL']))->json('outOfStockControlPreference');
            } catch (ConnectorFailed $e) {
                // Not every country has these settings.
                $e->why === ConnectorFailed::REFUSED ?: throw $e;
            }
        }
        $known = array_filter($known, 'is_bool');

        return $known === [] ? null : ! in_array(false, $known, true);
    }

    /** Switches the setting on, because the seller asked for it. */
    public function keepSoldOut(Channel $channel): void
    {
        $markets = $channel->setting('markets', []);
        foreach ($this->places($markets) as $market) {
            try {
                $this->preferences($channel, $market, fn ($http, string $address): Response => $http->asJson()->patch($address, ['outOfStockControlPreference' => true]));
            } catch (ConnectorFailed $e) {
                $e->why === ConnectorFailed::REFUSED ?: throw $e;
            }
        }
        $channel->update(['settings' => ['keeps_sold_out' => $this->keepsSoldOut($channel, $markets)] + ($channel->settings ?? [])]);
    }

    /** @return list<string> */
    private function places(array $markets): array
    {
        return array_values(array_unique(array_map(static fn (string $m): string => $m === 'EBAY_MOTORS_US' ? 'EBAY_US' : $m, $markets ?: ['EBAY_US'])));
    }

    private function preferences(Channel $channel, string $market, callable $ask): Response
    {
        return $this->withToken($channel, fn (string $token): Response => $ask($this->http()->withToken($token)->withHeaders(['X-EBAY-C-MARKETPLACE-ID' => $market]), config('inventory.ebay.api_url').'/sell/account/v2/user_preferences'));
    }

    // ---- Orders -------------------------------------------------------------------------------

    /** Only orders whose checkout is done; the cursor is how many were read. */
    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        $answer = $this->withToken($channel, fn (string $token): Response => $this->http()->withToken($token)->get(config('inventory.ebay.api_url').'/sell/fulfillment/v1/order',
            ['filter' => 'lastmodifieddate:['.gmdate('Y-m-d\TH:i:s', $since->getTimestamp()).'.000Z..]', 'limit' => self::PAGE, 'offset' => (int) $cursor]));
        $orders = [];
        foreach ($answer->json('orders') ?? [] as $o) {
            $sent = ($o['orderFulfillmentStatus'] ?? '') === 'FULFILLED';
            // "PENDING" can also be a refund on its way, and unpaid orders are not in this list, so it says nothing here.
            $status = match (true) {
                ($o['cancelStatus']['cancelState'] ?? '') === 'CANCELED' => Order::CANCELLED,
                ($o['orderPaymentStatus'] ?? '') === 'FULLY_REFUNDED' => $sent ? Order::RETURNED : Order::CANCELLED,
                default => $sent ? Order::SHIPPED : Order::OPEN,
            };
            $lines = [];
            $currency = null;
            foreach ($o['lineItems'] ?? [] as $l) {
                $quantity = (int) $l['quantity'];
                $cost = $l['discountedLineItemCost'] ?? $l['lineItemCost'] ?? [];
                $currency ??= $cost['currency'] ?? null;
                $sku = (string) ($l['sku'] ?? '');
                $item = (string) ($l['legacyItemId'] ?? '');
                $lines[] = ['id' => (string) $l['lineItemId'], 'listings' => array_values(array_filter([$sku !== '' ? $item.'/'.$sku : '', $item])), 'sku' => $sku, 'title' => (string) ($l['title'] ?? $sku), 'quantity' => $quantity,
                    'status' => $status === Order::OPEN && ($l['lineItemFulfillmentStatus'] ?? '') === 'FULFILLED' ? Order::SHIPPED : $status,
                    'price_minor' => $quantity > 0 ? intdiv(self::minor($cost['value'] ?? 0), $quantity) : 0];
            }
            $orders[] = ['id' => (string) $o['orderId'], 'number' => (string) $o['orderId'], 'status' => $status, 'currency' => (string) ($currency ?? $channel->setting('currency', 'USD')),
                'ordered_at' => CarbonImmutable::parse($o['creationDate']), 'lines' => $lines];
        }
        $read = (int) $cursor + count($orders);

        return [$orders, $orders !== [] && $read < (int) $answer->json('total') ? (string) $read : null];
    }

    // -------------------------------------------------------------------------------------------

    private function graph(Channel $channel, string $query, array $variables): array
    {
        $answer = $this->withToken($channel, function (string $token) use ($query, $variables): Response {
            $answer = $this->http()->withToken($token)->asJson()->post(config('inventory.ebay.graphql_url'), ['query' => $query, 'variables' => $variables]);
            // GraphQL answers 200 also when the token is too old.
            if ($answer->successful() && $answer->json('data') === null && preg_match('/access token|unauthori[sz]ed/i', (string) $answer->json('errors.0.message'))) {
                throw ConnectorFailed::keys($this->shutOut());
            }

            return $answer;
        });
        $errors = $answer->json('errors') ?? [];
        if ($errors !== [] && array_filter($answer->json('data') ?? []) === []) {
            $say = (string) ($errors[0]['message'] ?? '');
            throw preg_match('/too many|rate limit|timed? ?out|internal|unavailable/i', $say) ? ConnectorFailed::later('eBay is busy at the moment.') : ConnectorFailed::refused('eBay refused the request: '.Str::limit($say, 160));
        }

        return $answer->json('data') ?? [];
    }
}

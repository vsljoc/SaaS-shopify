<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Shopify's GraphQL Admin API. Stock is set at one location, as "available". A store comes in one of two ways: its owner
 * installs our own app from the Shopify App Store (ShopifySignInController), or enters the keys of an app they made for
 * their own store.
 */
final class Shopify extends SignInConnector
{
    /** What our app asks for. A "write" right includes the "read" right of the same name. */
    public const SCOPES = ['write_products', 'write_inventory', 'read_locations', 'read_orders'];

    protected function kind(): string
    {
        return 'shopify';
    }

    protected function label(): string
    {
        return 'Shopify';
    }

    /** Through our own app; otherwise with keys of the seller's own. */
    private static function byApp(Channel $channel): bool
    {
        return array_intersect_key($channel->credentials ?? [], ['client_id' => true, 'admin_token' => true]) === [];
    }

    // ---- Signing in through our own app -------------------------------------------------------

    public static function isShop(mixed $shop): bool
    {
        return is_string($shop) && preg_match('/^[a-z0-9][a-z0-9-]{0,80}\.myshopify\.com$/D', $shop) === 1;
    }

    /**
     * Did Shopify write this address? It signs everything in it with the secret of our app.
     *
     * @return array<string, string>|null what the address says, null when it is not from Shopify
     */
    public function signed(string $query): ?array
    {
        parse_str($query, $given);
        $mark = $given['hmac'] ?? null;
        unset($given['hmac'], $given['signature']);
        if (! is_string($mark) || array_filter($given, 'is_array') !== []) {
            return null;
        }
        ksort($given, SORT_STRING);
        $right = hash_equals(hash_hmac('sha256', http_build_query($given, '', '&', PHP_QUERY_RFC3986), $this->app()['client_secret']), $mark);

        return $right && self::isShop($given['shop'] ?? null) ? $given : null;
    }

    /** @param  string  $shop  the store; it always comes from Shopify, sellers are never asked for it */
    public function signInUrl(string $state, string $proof, string $back, string $shop = ''): string
    {
        if (! self::isShop($shop)) {
            throw ConnectorFailed::refused('Open the app in your Shopify admin. You come back here from there.');
        }

        return 'https://'.$shop.'/admin/oauth/authorize?'.http_build_query(['client_id' => $this->app()['client_id'], 'scope' => implode(',', self::SCOPES), 'redirect_uri' => $back, 'state' => $state], '', '&', PHP_QUERY_RFC3986);
    }

    /** @param  array<string, mixed>  $answer  as signed() gave it */
    public function access(array $answer, string $proof, string $back): array
    {
        $shop = self::isShop($answer['shop'] ?? null) ? $answer['shop'] : throw ConnectorFailed::refused('This is not a Shopify store address.');
        // expiring: from public apps Shopify takes only tokens that end and are renewed.
        $given = $this->tokens(fn (): Response => $this->tokenAddress($shop, ['code' => (string) ($answer['code'] ?? ''), 'expiring' => 1]));
        $scopes = explode(',', str_replace(' ', '', (string) $given->json('scope')));
        $missing = array_filter(self::SCOPES, static fn (string $s): bool => ! in_array($s, $scopes, true) && ! in_array(str_replace('read_', 'write_', $s), $scopes, true));
        if ($missing !== []) {
            throw ConnectorFailed::refused('Shopify did not give every right that is needed ('.implode(', ', $missing).'). Open the app in Shopify again and agree to all of them.');
        }
        if (! is_string($given->json('refresh_token')) || $given->json('refresh_token') === '') {
            throw ConnectorFailed::refused('Shopify gave no lasting access. Open the app in Shopify again.');
        }

        return ['credentials' => ['shop' => $shop, 'refresh_token' => $given->json('refresh_token')], 'token' => (string) $given->json('access_token'), 'seconds' => (int) $given->json('expires_in', 3600)];
    }

    /**
     * Only one process at a time may get new access to a store: with every new one Shopify ends the older refresh tokens.
     *
     * @template T
     *
     * @param  callable(): T  $do  has to save what it got
     * @return T
     *
     * @throws ConnectorFailed
     */
    public function alone(string $shop, callable $do): mixed
    {
        try {
            return Cache::lock('shopify-access.'.$shop, 90)->block(25, $do);
        } catch (LockTimeoutException) {
            throw ConnectorFailed::later('We are signing in to this store at Shopify already. Try again in a minute.');
        }
    }

    /** A token lives an hour. @return array{0: string, 1: int} */
    private function renew(Channel $channel): array
    {
        if (! $channel->exists) {
            // Access that is being tried right after the sign-in, which holds the lock already. When it is refused, newer access will not help.
            throw ConnectorFailed::keys($this->shutOut());
        }

        return $this->alone($this->shop($channel), function () use ($channel): array {
            $now = Channel::query()->connected()->find($channel->id, ['id', 'credentials', 'access_token', 'token_expires_at']);
            if ($now && $now->access_token && $now->access_token !== $channel->access_token && $now->token_expires_at?->subMinute()->isFuture()) {
                // Renewed while we waited, or the owner opened the app in Shopify. What is saved counts, so nothing is written here.
                $channel->forceFill(['credentials' => $now->credentials, 'access_token' => $now->access_token, 'token_expires_at' => $now->token_expires_at])->syncOriginalAttributes(['credentials', 'access_token', 'token_expires_at']);

                return [$now->access_token, (int) now()->diffInSeconds($now->token_expires_at)];
            }
            $keys = ($now ?? $channel)->credentials;
            if (empty($keys['refresh_token'])) {
                throw ConnectorFailed::keys($this->shutOut());
            }
            $given = $this->tokens(fn (): Response => $this->tokenAddress($this->shop($channel), ['grant_type' => 'refresh_token', 'refresh_token' => $keys['refresh_token']]));
            [$token, $seconds] = [(string) $given->json('access_token'), (int) $given->json('expires_in', 3600)];
            // The old refresh token ends only when the new one is used, so nothing is lost when this answer does not reach us.
            $channel->fill(['credentials' => ['refresh_token' => (string) ($given->json('refresh_token') ?: $keys['refresh_token'])] + $keys, 'access_token' => $token, 'token_expires_at' => now()->addSeconds(max(60, $seconds))])->save();

            return [$token, $seconds];
        });
    }

    private function tokenAddress(string $shop, array $form): Response
    {
        $app = $this->app();

        return $this->http()->asForm()->post('https://'.$shop.'/admin/oauth/access_token', ['client_id' => $app['client_id'], 'client_secret' => $app['client_secret']] + $form);
    }

    protected function withToken(Channel $channel, callable $ask): Response
    {
        if (! self::byApp($channel)) {
            return HttpConnector::withToken($channel, $ask);
        }
        try {
            return parent::withToken($channel, $ask);
        } catch (ConnectorFailed $e) {
            throw $e->why === ConnectorFailed::KEYS ? ConnectorFailed::keys('Shopify does not let us in to this store any more. Sign in again, or open the app in your Shopify admin.') : $e;
        }
    }

    protected function shutOut(): string
    {
        return HttpConnector::shutOut();
    }

    /** Shopify turned our app away, not this seller: the platform owner is told, and the seller has nothing to do. */
    private function ours(string $message): ConnectorFailed
    {
        $this->apps->refused('shopify');

        return ConnectorFailed::later($message.' That is ours to fix: we try again by ourselves.');
    }

    // ---- The store ----------------------------------------------------------------------------

    public function check(Channel $channel): array
    {
        $data = $this->query($channel, '{ shop { name currencyCode } locations(first: 50) { nodes { id name fulfillsOnlineOrders } } }');
        $locations = collect($data['locations']['nodes'] ?? []);
        $location = $locations->firstWhere('fulfillsOnlineOrders', true) ?? $locations->first();
        if (! $location) {
            throw ConnectorFailed::refused('This Shopify store has no location to keep stock at.');
        }

        return ['name' => (string) $data['shop']['name'], 'account' => $this->shop($channel), 'settings' => [
            'by_app' => self::byApp($channel), 'location_id' => $location['id'], 'location_name' => $location['name'], 'locations' => $locations->pluck('name', 'id')->all(), 'currency' => $data['shop']['currencyCode'] ?? 'INR',
        ]];
    }

    public function listings(Channel $channel, ?string $cursor): array
    {
        $data = $this->query($channel, 'query ($after: String, $location: ID!) { productVariants(first: 50, after: $after) { nodes { id sku title price compareAtPrice product { id title }
            inventoryItem { id tracked inventoryLevel(locationId: $location) { quantities(names: ["available"]) { quantity } } } } pageInfo { hasNextPage endCursor } } }',
            ['after' => $cursor, 'location' => $channel->setting('location_id')])['productVariants'];
        $rows = [];
        foreach ($data['nodes'] as $v) {
            $stock = $v['inventoryItem']['inventoryLevel']['quantities'][0]['quantity'] ?? null;
            $rows[] = [
                'external_id' => $v['id'], 'sku' => (string) ($v['sku'] ?? ''), 'title' => $v['product']['title'].($v['title'] === 'Default Title' ? '' : ' · '.$v['title']),
                'quantity' => $v['inventoryItem']['tracked'] ? $stock : null, 'meta' => array_filter(['inventory_item' => $v['inventoryItem']['id'], 'product' => $v['product']['id'] ?? null]),
                'price' => self::price($v['price'] ?? 0, $channel->setting('currency', 'INR')),
            ];
        }

        return [$rows, $data['pageInfo']['hasNextPage'] ? $data['pageInfo']['endCursor'] : null];
    }

    public function batch(): int
    {
        return 100;
    }

    public function send(Channel $channel, array $updates): array
    {
        $results = [];
        // One wrong line makes Shopify refuse the whole list, so the wrong ones are taken out and the rest sent again.
        for ($try = 0; $updates !== [] && $try < 3; $try++) {
            $data = $this->query($channel, 'mutation ($input: InventorySetQuantitiesInput!) { inventorySetQuantities(input: $input) @idempotent(key: "'.Str::uuid().'") { userErrors { code field message } } }', ['input' => [
                'name' => 'available', 'reason' => 'correction',
                'quantities' => array_map(static fn (array $u): array => [
                    'inventoryItemId' => $u[0]->meta['inventory_item'] ?? '', 'locationId' => $channel->setting('location_id'), 'quantity' => $u[1], 'changeFromQuantity' => null,
                ], $updates),
            ]]);
            $errors = $data['inventorySetQuantities']['userErrors'] ?? [];
            if ($errors === []) {
                foreach ($updates as [$listing]) {
                    $results[$listing->id] = null;
                }

                return $results;
            }
            $wrong = [];
            foreach ($errors as $error) {
                $index = collect($error['field'] ?? [])->first(static fn ($part): bool => is_numeric($part));
                if ($index === null || ! isset($updates[(int) $index])) {
                    throw ConnectorFailed::refused('Shopify did not take the stock: '.Str::limit((string) $error['message'], 200));
                }
                $wrong[(int) $index] = Str::limit((string) $error['message'], 200);
            }
            foreach ($wrong as $index => $message) {
                $results[$updates[$index][0]->id] = $message;
            }
            $updates = array_values(array_diff_key($updates, $wrong));
        }
        foreach ($updates as [$listing]) {
            $results[$listing->id] = 'Shopify refused other lines of the same list. It will be sent again.';
        }

        return $results;
    }

    public function priceBatch(): int
    {
        return 50;
    }

    /** Shopify takes prices product by product. Needs the right "write_products". */
    public function sendPrices(Channel $channel, array $updates): array
    {
        $results = [];
        $products = [];
        foreach ($updates as [$listing, $minor]) {
            if (isset($listing->meta['product'])) {
                $products[$listing->meta['product']][] = [$listing, ['id' => $listing->external_id, 'price' => self::decimal($minor)]];
            } else {
                $results[$listing->id] = 'We do not know its product at Shopify yet. Read the listings again.';
            }
        }
        foreach ($products as $product => $variants) {
            try {
                $errors = $this->query($channel, 'mutation ($product: ID!, $variants: [ProductVariantsBulkInput!]!) { productVariantsBulkUpdate(productId: $product, variants: $variants, allowPartialUpdates: true) { userErrors { code field message } } }',
                    ['product' => $product, 'variants' => array_column($variants, 1)])['productVariantsBulkUpdate']['userErrors'] ?? [];
            } catch (ConnectorFailed $e) {
                if ($e->why === ConnectorFailed::REFUSED) {
                    $errors = [['message' => $e->getMessage()]];
                } elseif ($results === []) {
                    throw $e;
                } else {
                    break; // What was accepted counts; the rest follows with the next run.
                }
            }
            $wrong = [];
            foreach ($errors as $error) {
                $index = collect($error['field'] ?? [])->first(static fn ($part): bool => is_numeric($part));
                $wrong[$index === null ? 'all' : (int) $index] = Str::limit((string) $error['message'], 200);
            }
            foreach ($variants as $i => [$listing]) {
                $results[$listing->id] = $wrong[$i] ?? $wrong['all'] ?? null;
            }
        }

        return $results;
    }

    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        $data = $this->query($channel, 'query ($after: String, $changed: String!) { orders(first: 10, after: $after, sortKey: UPDATED_AT, query: $changed) { nodes { id name createdAt cancelledAt
            lineItems(first: 20) { '.self::LINES.' } } pageInfo { hasNextPage endCursor } } }', ['after' => $cursor, 'changed' => "updated_at:>='".self::utc($since)."'"])['orders'];
        $orders = [];
        foreach ($data['nodes'] as $o) {
            $lines = $o['lineItems']['nodes'];
            $page = $o['lineItems']['pageInfo'];
            while ($page['hasNextPage']) {
                $more = $this->query($channel, 'query ($id: ID!, $after: String) { order(id: $id) { lineItems(first: 50, after: $after) { '.self::LINES.' } } }', ['id' => $o['id'], 'after' => $page['endCursor']])['order']['lineItems'];
                array_push($lines, ...$more['nodes']);
                $page = $more['pageInfo'];
            }
            // currentQuantity leaves out pieces that were taken out of the order or refunded; some of those were not put back.
            $lost = collect($lines)->contains(static fn (array $l): bool => $l['currentQuantity'] < $l['quantity']) ? $this->notRestocked($channel, $o['id']) : [];
            $orders[] = [
                'id' => $o['id'], 'number' => $o['name'], 'status' => $o['cancelledAt'] ? Order::CANCELLED : Order::OPEN, 'ordered_at' => CarbonImmutable::parse($o['createdAt']),
                'currency' => $lines[0]['discountedUnitPriceSet']['shopMoney']['currencyCode'] ?? (string) $channel->setting('currency', 'INR'),
                'lines' => array_map(static fn (array $l): array => [
                    'id' => $l['id'], 'listings' => array_filter([$l['variant']['id'] ?? null]), 'sku' => (string) ($l['sku'] ?? ''), 'title' => (string) $l['name'], 'quantity' => (int) $l['quantity'],
                    'cancelled' => max(0, (int) $l['quantity'] - (int) $l['currentQuantity'] - ($lost[$l['id']] ?? 0)), 'lost' => $lost[$l['id']] ?? 0, 'price_minor' => self::minor($l['discountedUnitPriceSet']['shopMoney']['amount'] ?? 0),
                ], $lines),
            ];
        }

        return [$orders, $data['pageInfo']['hasNextPage'] ? $data['pageInfo']['endCursor'] : null];
    }

    /** Pieces refunded without going back into stock. @return array<string, int> line id => pieces */
    private function notRestocked(Channel $channel, string $orderId): array
    {
        $lost = [];
        foreach ($this->query($channel, 'query ($id: ID!) { order(id: $id) { refunds(first: 20) { refundLineItems(first: 40) { nodes { quantity restockType lineItem { id } } } } } }', ['id' => $orderId])['order']['refunds'] ?? [] as $refund) {
            foreach ($refund['refundLineItems']['nodes'] ?? [] as $l) {
                if ($l['restockType'] === 'NO_RESTOCK') {
                    $lost[$l['lineItem']['id']] = ($lost[$l['lineItem']['id']] ?? 0) + (int) $l['quantity'];
                }
            }
        }

        return $lost;
    }

    private const LINES = 'nodes { id sku name quantity currentQuantity variant { id } discountedUnitPriceSet { shopMoney { amount currencyCode } } } pageInfo { hasNextPage endCursor }';

    protected function newToken(Channel $channel): array
    {
        if (self::byApp($channel)) {
            return $this->renew($channel);
        }
        $keys = $channel->credentials;
        if (! empty($keys['admin_token'])) {
            return [$keys['admin_token'], 86400 * 365];
        }
        $answer = $this->ask(fn (): Response => $this->http()->asForm()->post('https://'.$this->shop($channel).'/admin/oauth/access_token', [
            'client_id' => $keys['client_id'] ?? '', 'client_secret' => $keys['client_secret'] ?? '', 'grant_type' => 'client_credentials',
        ]));

        return [(string) $answer->json('access_token'), (int) $answer->json('expires_in', 3600)];
    }

    /** @return array<string, mixed> */
    private function query(Channel $channel, string $query, array $variables = []): array
    {
        $url = 'https://'.$this->shop($channel).'/admin/api/'.config('inventory.shopify.version').'/graphql.json';
        $byApp = self::byApp($channel);
        $answer = $this->withToken($channel, function (string $token) use ($url, $query, $variables, $byApp): Response {
            $answer = $this->http()->withHeaders(['X-Shopify-Access-Token' => $token])->post($url, ['query' => $query] + ($variables === [] ? [] : ['variables' => $variables]));

            // Shopify lets a public app in only from the addresses on its IP allowlist.
            return $byApp && $answer->status() === 403 ? throw $this->ours('Shopify does not let this platform in right now.') : $answer;
        });
        $error = $answer->json('errors.0') ?? (is_string($answer->json('errors')) ? ['message' => $answer->json('errors')] : null);
        if ($error !== null) {
            if ($byApp && str_contains((string) ($error['message'] ?? ''), 'not approved to access')) {
                throw $this->ours('Shopify has not allowed this platform to read orders yet.');
            }
            throw match ($error['extensions']['code'] ?? '') {
                'THROTTLED' => ConnectorFailed::later('Shopify asked us to slow down.', 10),
                'ACCESS_DENIED' => ConnectorFailed::keys('The Shopify app lacks a permission: '.Str::limit((string) ($error['message'] ?? ''), 200)),
                default => ConnectorFailed::refused('Shopify refused the request: '.Str::limit((string) ($error['message'] ?? 'unknown reason'), 200)),
            };
        }

        return $answer->json('data') ?? throw ConnectorFailed::later('Shopify gave an empty answer.');
    }

    private function shop(Channel $channel): string
    {
        $shop = strtolower((string) ($channel->credentials['shop'] ?? $channel->setting('account', '')));

        // The keys go to this address: never anywhere else than a Shopify store.
        return self::isShop($shop) ? $shop : throw ConnectorFailed::refused('This is not a Shopify store address.');
    }
}

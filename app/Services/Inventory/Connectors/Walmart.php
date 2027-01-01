<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Walmart's US Marketplace API. Stock is set at one warehouse. The number Walmart takes includes the pieces that are
 * ordered but not shipped yet ("reserved"), so those are added to what we want to offer.
 */
final class Walmart extends SignInConnector
{
    private const WFS_PAGE = 300;

    /** Walmart shows orders of the last 180 days. */
    private const ORDER_DAYS = 179;

    protected function kind(): string
    {
        return 'walmart';
    }

    protected function label(): string
    {
        return 'Walmart';
    }

    // ---- Signing in ---------------------------------------------------------------------------

    public function signInUrl(string $state, string $proof, string $back): string
    {
        return config('inventory.walmart.sign_in_url').'?'.http_build_query(['responseType' => 'code', 'clientId' => $this->app()['client_id'], 'redirectUri' => $back, 'clientType' => 'seller',
            'nonce' => substr(hash('sha256', $proof), 0, 32), 'state' => $state], '', '&', PHP_QUERY_RFC3986);
    }

    public function access(array $answer, string $proof, string $back): array
    {
        $seller = (string) ($answer['sellerId'] ?? '');
        if (! preg_match('/^[A-Za-z0-9._-]{1,80}$/', $seller)) {
            throw ConnectorFailed::refused('Walmart did not say whose account this is. Try again.');
        }
        $given = $this->tokens(fn (): Response => $this->tokenAddress($seller, ['grant_type' => 'authorization_code', 'code' => (string) $answer['code'], 'redirect_uri' => $back]));

        return ['credentials' => ['refresh_token' => (string) $given->json('refresh_token'), 'seller_id' => $seller], 'token' => (string) $given->json('access_token'), 'seconds' => (int) $given->json('expires_in', 900)];
    }

    protected function newToken(Channel $channel): array
    {
        $given = $this->tokens(fn (): Response => $this->tokenAddress((string) ($channel->credentials['seller_id'] ?? ''), ['grant_type' => 'refresh_token', 'refresh_token' => (string) ($channel->credentials['refresh_token'] ?? '')]));

        return [(string) $given->json('access_token'), (int) $given->json('expires_in', 900)];
    }

    private function tokenAddress(string $seller, array $form): Response
    {
        $app = $this->app();

        return $this->named()->withBasicAuth($app['client_id'], $app['client_secret'])->withHeaders(['WM_PARTNER.ID' => $seller])->asForm()->post(config('inventory.walmart.api_url').'/v3/token', $form);
    }

    // ---- Listings -----------------------------------------------------------------------------

    public function check(Channel $channel): array
    {
        $may = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/v3/token/detail'))->json('scopes') ?? [];
        foreach (['item' => ['items', ['full_access', 'view_only']], 'inventory' => ['stock', ['full_access']], 'orders' => ['orders', ['full_access', 'view_only']]] as $scope => [$what, $enough]) {
            if (isset($may[$scope]) && ! in_array($may[$scope], $enough, true)) {
                throw ConnectorFailed::refused('Walmart did not give us access to your '.$what.'. Connect again and allow it.');
            }
        }
        $warehouses = collect($this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/v3/settings/shipping/shipnodes'))->json() ?? [])
            ->filter(static fn ($n): bool => is_array($n) && ($n['shipNode'] ?? '') !== '' && ($n['status'] ?? 'ACTIVE') === 'ACTIVE');
        $one = $warehouses->first(static fn (array $n): bool => ($n['nodeType'] ?? '') !== '3PL') ?? $warehouses->first();

        return ['name' => 'Walmart', 'account' => (string) $channel->credentials['seller_id'], 'settings' => ['currency' => 'USD',
            'location_id' => isset($one) ? (string) $one['shipNode'] : null, 'location_name' => isset($one) ? (string) ($one['shipNodeName'] ?? $one['shipNode']) : null]];
    }

    /**
     * In three steps, because Walmart keeps names and numbers apart: the items, those Walmart ships itself (WFS), and
     * the stock. The cursor is "step|Walmart's cursor". Rows of the last two only add to items already read ("known").
     */
    public function listings(Channel $channel, ?string $cursor): array
    {
        [$step, $after] = explode('|', $cursor ?? 'items|*', 2);

        return match ($step) {
            'items' => $this->items($channel, $after), 'wfs' => $this->heldByWalmart($channel, (int) $after), default => $this->numbers($channel, $after),
        };
    }

    private function items(Channel $channel, string $after): array
    {
        $answer = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/v3/items', ['lifecycleStatus' => 'ACTIVE', 'limit' => 200, 'nextCursor' => $after]));
        $found = $answer->json('ItemResponse') ?? [];
        $rows = array_map(static fn (array $i): array => ['external_id' => (string) $i['sku'], 'sku' => (string) $i['sku'], 'title' => (string) ($i['productName'] ?? $i['sku']),
            'price' => self::price($i['price']['amount'] ?? 0, $i['price']['currency'] ?? 'USD')], $found);
        $next = (string) $answer->json('nextCursor');

        return [$rows, $found !== [] && $next !== '' ? 'items|'.$next : 'wfs|0'];
    }

    private function heldByWalmart(Channel $channel, int $offset): array
    {
        try {
            $payload = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/v3/fulfillment/inventory', ['limit' => self::WFS_PAGE, 'offset' => $offset]))->json('payload') ?? [];
        } catch (ConnectorFailed $e) {
            // Most sellers are not part of WFS, and Walmart says no to them here.
            return $e->why === ConnectorFailed::LATER ? throw $e : [[], 'stock|'];
        }
        $found = $payload['inventory'] ?? [];
        $rows = array_map(static fn (array $i): array => ['known' => true, 'external_id' => (string) ($i['sku'] ?? $i['itemInformation']['sku'] ?? ''), 'fulfilled_by_channel' => true], $found);

        return [$rows, count($found) === self::WFS_PAGE ? 'wfs|'.($offset + self::WFS_PAGE) : 'stock|'];
    }

    private function numbers(Channel $channel, string $after): array
    {
        $answer = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/v3/inventories', ['limit' => 50] + ($after !== '' ? ['nextCursor' => $after] : [])));
        $rows = [];
        $elsewhere = $after === '' ? 0 : (int) $channel->setting('elsewhere', 0);
        foreach ($answer->json('elements.inventories') ?? [] as $i) {
            [$ours, $others] = $this->atOurs($channel, $i['nodes'] ?? []);
            $elsewhere += $others > 0 ? 1 : 0;
            $rows[] = ['known' => true, 'external_id' => (string) $i['sku'], 'quantity' => $ours === null ? null : self::amount($ours, 'availToSellQty')];
        }
        $next = (string) $answer->json('meta.nextCursor');
        $channel->settings = ['elsewhere' => $elsewhere] + ($channel->settings ?? []);

        return [$rows, $rows !== [] && $next !== '' ? 'stock|'.$next : null];
    }

    /** What is at the warehouse we set, and how many pieces are on sale at others. @return array{0: ?array<string, mixed>, 1: int} */
    private function atOurs(Channel $channel, array $nodes): array
    {
        $place = (string) $channel->setting('location_id', '');
        $ours = collect($nodes)->first(static fn (array $n): bool => $place === '' || (string) ($n['shipNode'] ?? '') === $place);

        return [$ours, collect($nodes)->reject(static fn (array $n): bool => $n === $ours)->sum(static fn (array $n): int => self::amount($n, 'availToSellQty'))];
    }

    private static function amount(array $node, string $what): int
    {
        return (int) ($node[$what]['amount'] ?? 0);
    }

    // ---- Stock --------------------------------------------------------------------------------

    public function batch(): int
    {
        return 10;
    }

    public function send(Channel $channel, array $updates): array
    {
        $results = [];
        $place = (string) $channel->setting('location_id', '');
        $at = $place === '' ? [] : ['shipNode' => $place];
        foreach ($updates as [$listing, $quantity]) {
            $sku = $listing->external_id;
            try {
                $reserved = $this->reserved($channel, $sku, $at);
                $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->asJson()->put($base.'/v3/inventory?'.http_build_query(['sku' => $sku] + $at, '', '&', PHP_QUERY_RFC3986),
                    ['sku' => $sku, 'quantity' => ['unit' => 'EACH', 'amount' => $quantity + $reserved]]));
                $results[$listing->id] = null;
            } catch (ConnectorFailed $e) {
                if ($e->why !== ConnectorFailed::REFUSED) {
                    // What went through is kept; the rest waits for the next run.
                    return $results !== [] && $e->why === ConnectorFailed::LATER ? $results : throw $e;
                }
                $results[$listing->id] = $e->getMessage();
            }
        }

        return $results;
    }

    public function priceBatch(): int
    {
        return 10;
    }

    /** One request per item, and Walmart takes about a hundred an hour. It shows a new price within five minutes. */
    public function sendPrices(Channel $channel, array $updates): array
    {
        $results = [];
        foreach ($updates as [$listing, $minor, $currency]) {
            try {
                $answer = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->asJson()->put($base.'/v3/price',
                    ['sku' => $listing->external_id, 'pricing' => [['currentPriceType' => 'BASE', 'currentPrice' => ['currency' => $currency, 'amount' => $minor / 100]]]]));
                $no = $answer->json('errors.0') ?? $answer->json('error.0');
                $results[$listing->id] = $no === null ? null : Str::limit((string) ($no['description'] ?? $no['info'] ?? 'Walmart did not accept the price.'), 200);
            } catch (ConnectorFailed $e) {
                if ($e->why !== ConnectorFailed::REFUSED) {
                    return $results !== [] && $e->why === ConnectorFailed::LATER ? $results : throw $e;
                }
                $results[$listing->id] = $e->getMessage();
            }
        }

        return $results;
    }

    /** Ordered but not shipped yet. An item without a number has none. */
    private function reserved(Channel $channel, string $sku, array $at): int
    {
        try {
            $nodes = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/v3/inventories/'.rawurlencode($sku), $at))->json('nodes') ?? [];
        } catch (ConnectorFailed $e) {
            return $e->why === ConnectorFailed::REFUSED ? 0 : throw $e;
        }
        [$ours] = $this->atOurs($channel, $nodes);

        return $ours === null ? 0 : self::amount($ours, 'reservedQty');
    }

    // ---- Orders -------------------------------------------------------------------------------

    /** Items the seller ships; Walmart leaves its own out. Its cursor is the query of the next page. */
    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        if ($cursor !== null && ! str_starts_with($cursor, '?')) {
            throw ConnectorFailed::refused('Walmart gave an unexpected address for the next page of orders.');
        }
        $answer = $this->call($channel, fn (PendingRequest $http, string $base): Response => $cursor !== null ? $http->get($base.'/v3/orders'.$cursor)
            : $http->get($base.'/v3/orders', ['createdStartDate' => self::utc(now()->subDays(self::ORDER_DAYS)), 'lastModifiedStartDate' => self::utc($since), 'shipNodeType' => 'SellerFulfilled', 'limit' => 200]));
        $orders = [];
        foreach (self::list($answer->json('list.elements.order')) as $o) {
            $lines = [];
            $currency = null;
            foreach (self::list($o['orderLines']['orderLine'] ?? null) as $l) {
                $quantity = (int) ($l['orderLineQuantity']['amount'] ?? 1);
                $states = [];
                foreach (self::list($l['orderLineStatuses']['orderLineStatus'] ?? null) as $s) {
                    $states[mb_strtolower((string) $s['status'])] = ($states[mb_strtolower((string) $s['status'])] ?? 0) + (int) ($s['statusQuantity']['amount'] ?? $quantity);
                }
                $cancelled = min($quantity, $states['cancelled'] ?? 0);
                $price = collect(self::list($l['charges']['charge'] ?? null))->firstWhere('chargeType', 'PRODUCT')['chargeAmount'] ?? [];
                $currency ??= $price['currency'] ?? null;
                $sku = (string) ($l['item']['sku'] ?? '');
                $lines[] = ['id' => (string) $l['lineNumber'], 'listings' => [$sku], 'sku' => $sku, 'title' => (string) ($l['item']['productName'] ?? $sku), 'quantity' => $quantity, 'cancelled' => $cancelled, 'price_minor' => self::minor($price['amount'] ?? 0),
                    'status' => match (true) {
                        $cancelled >= $quantity => Order::CANCELLED, isset($states['refund']) => Order::RETURNED, isset($states['shipped']) || isset($states['delivered']) => Order::SHIPPED, default => Order::OPEN,
                    }];
            }
            if ($lines !== []) {
                $id = (string) $o['purchaseOrderId'];
                $orders[] = ['id' => $id, 'number' => $id, 'status' => $lines[0]['status'], 'currency' => (string) ($currency ?? 'USD'), 'lines' => $lines,
                    'ordered_at' => is_numeric($o['orderDate']) ? CarbonImmutable::createFromTimestampMsUTC($o['orderDate']) : CarbonImmutable::parse($o['orderDate'])];
            }
        }
        $next = (string) $answer->json('list.meta.nextCursor');

        return [$orders, $orders !== [] && $next !== '' ? $next : null];
    }

    /** One of something comes without a list around it. */
    private static function list(mixed $value): array
    {
        return ! is_array($value) || $value === [] ? [] : (array_is_list($value) ? $value : [$value]);
    }

    // -------------------------------------------------------------------------------------------

    /** Walmart wants a new number on every question, and the name of its own service. */
    private function named(): PendingRequest
    {
        return $this->http()->withHeaders(['WM_QOS.CORRELATION_ID' => (string) Str::uuid(), 'WM_SVC.NAME' => 'Walmart Marketplace']);
    }

    /** @param callable(PendingRequest, string): Response $ask */
    private function call(Channel $channel, callable $ask): Response
    {
        return $this->withToken($channel, fn (string $token): Response => $ask($this->named()->withHeaders(['WM_SEC.ACCESS_TOKEN' => $token]), config('inventory.walmart.api_url')));
    }
}

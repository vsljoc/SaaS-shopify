<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/** Shopify's GraphQL Admin API. Stock is set at one location, as "available". */
final class Shopify extends HttpConnector
{
    protected function label(): string
    {
        return 'Shopify';
    }

    public function check(Channel $channel): array
    {
        $data = $this->query($channel, '{ shop { name currencyCode } locations(first: 50) { nodes { id name fulfillsOnlineOrders } } }');
        $locations = collect($data['locations']['nodes'] ?? []);
        $location = $locations->firstWhere('fulfillsOnlineOrders', true) ?? $locations->first();
        if (! $location) {
            throw ConnectorFailed::refused('This Shopify store has no location to keep stock at.');
        }

        return ['name' => (string) $data['shop']['name'], 'account' => $this->shop($channel), 'settings' => [
            'location_id' => $location['id'], 'location_name' => $location['name'], 'locations' => $locations->pluck('name', 'id')->all(), 'currency' => $data['shop']['currencyCode'] ?? 'INR',
        ]];
    }

    public function listings(Channel $channel, ?string $cursor): array
    {
        $data = $this->query($channel, 'query ($after: String, $location: ID!) { productVariants(first: 50, after: $after) { nodes { id sku title product { title }
            inventoryItem { id tracked inventoryLevel(locationId: $location) { quantities(names: ["available"]) { quantity } } } } pageInfo { hasNextPage endCursor } } }',
            ['after' => $cursor, 'location' => $channel->setting('location_id')])['productVariants'];
        $rows = [];
        foreach ($data['nodes'] as $v) {
            $stock = $v['inventoryItem']['inventoryLevel']['quantities'][0]['quantity'] ?? null;
            $rows[] = [
                'external_id' => $v['id'], 'sku' => (string) ($v['sku'] ?? ''), 'title' => $v['product']['title'].($v['title'] === 'Default Title' ? '' : ' · '.$v['title']),
                'quantity' => $v['inventoryItem']['tracked'] ? $stock : null, 'meta' => ['inventory_item' => $v['inventoryItem']['id']],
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
        $answer = $this->withToken($channel, fn (string $token): Response => $this->http()->withHeaders(['X-Shopify-Access-Token' => $token])
            ->post($url, ['query' => $query] + ($variables === [] ? [] : ['variables' => $variables])));
        $error = $answer->json('errors.0') ?? (is_string($answer->json('errors')) ? ['message' => $answer->json('errors')] : null);
        if ($error !== null) {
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
        $shop = strtolower((string) ($channel->credentials['shop'] ?? ''));

        // The keys go to this address: never anywhere else than a Shopify store.
        return preg_match('/^[a-z0-9][a-z0-9-]{0,80}\.myshopify\.com$/', $shop) ? $shop : throw ConnectorFailed::refused('This is not a Shopify store address.');
    }
}

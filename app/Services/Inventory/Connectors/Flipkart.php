<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/** Flipkart's Marketplace Seller API v3, with the seller's own application. */
final class Flipkart extends HttpConnector
{
    /** Orders are asked for in these three steps; each has its own dates. */
    private const STEPS = [
        ['type' => 'preDispatch', 'states' => ['APPROVED', 'PACKING_IN_PROGRESS', 'PACKED', 'FORM_FAILED', 'READY_TO_DISPATCH']],
        ['type' => 'postDispatch', 'states' => ['SHIPPED', 'DELIVERED', 'PICKUP_COMPLETE']],
        ['type' => 'cancelled'],
    ];

    protected function label(): string
    {
        return 'Flipkart';
    }

    public function check(Channel $channel): array
    {
        $this->post($channel, '/listings/v3/search', ['filters' => (object) [], 'page_id' => null]);

        return ['name' => 'Flipkart', 'account' => (string) $channel->credentials['client_id'], 'settings' => []];
    }

    public function listings(Channel $channel, ?string $cursor): array
    {
        $page = $this->post($channel, '/listings/v3/search', ['filters' => (object) [], 'page_id' => $cursor]);
        $rows = [];
        // The search gives names of listings only; their stock comes ten at a time.
        foreach (array_chunk($page->json('listings') ?? [], 10) as $chunk) {
            $details = $this->post($channel, '/listings/v3/details', ['sku_ids' => array_map(static fn (array $l): string => (string) $l['sku_id'], $chunk)])->json('available') ?? [];
            foreach ($chunk as $l) {
                $detail = $details[$l['sku_id']] ?? [];
                $locations = collect($detail['locations'] ?? []);
                $wanted = (string) ($channel->credentials['location_id'] ?? '');
                $location = $wanted === '' ? $locations->first() : $locations->firstWhere('id', $wanted);
                $rows[] = [
                    'external_id' => (string) $l['sku_id'], 'sku' => (string) $l['sku_id'], 'title' => (string) ($detail['product_title'] ?? $detail['title'] ?? $l['sku_id']), 'quantity' => $location ? (int) ($location['inventory'] ?? 0) : null,
                    'meta' => ['product_id' => (string) ($l['product_id'] ?? $detail['product_id'] ?? ''), 'location_id' => (string) ($location['id'] ?? $wanted), 'mrp' => self::minor($detail['price']['mrp'] ?? 0)],
                    'price' => self::price($detail['price']['selling_price'] ?? $detail['price']['flipkart_selling_price'] ?? 0, 'INR'),
                ];
            }
        }

        return [$rows, $page->json('has_more') ? $page->json('next_page_id') : null];
    }

    public function batch(): int
    {
        return 10;
    }

    public function send(Channel $channel, array $updates): array
    {
        $results = [];
        $body = [];
        $bySku = [];
        foreach ($updates as [$listing, $quantity]) {
            if (($listing->meta['location_id'] ?? '') === '' || ($listing->meta['product_id'] ?? '') === '') {
                $results[$listing->id] = 'Flipkart shows no location for this listing. Set its stock once in Flipkart, or enter your location ID.';
                continue;
            }
            $bySku[$listing->external_id] = $listing;
            $body[$listing->external_id] = ['product_id' => $listing->meta['product_id'], 'locations' => [['id' => $listing->meta['location_id'], 'inventory' => $quantity]]];
        }

        return $results + $this->update($channel, 'inventory', $body, $bySku);
    }

    public function priceBatch(): int
    {
        return 10;
    }

    /** Whole rupees only, and always together with the MRP, which stays as it is. */
    public function sendPrices(Channel $channel, array $updates): array
    {
        $results = [];
        $body = [];
        $bySku = [];
        foreach ($updates as [$listing, $minor]) {
            $mrp = (int) ($listing->meta['mrp'] ?? 0);
            if ($mrp < 100 || ($listing->meta['product_id'] ?? '') === '') {
                $results[$listing->id] = 'Flipkart shows no MRP for this listing. Set it once in Flipkart, then read the listings again.';
                continue;
            }
            $bySku[$listing->external_id] = $listing;
            $body[$listing->external_id] = ['product_id' => $listing->meta['product_id'], 'price' => ['mrp' => intdiv($mrp, 100), 'selling_price' => intdiv($minor, 100), 'currency' => 'INR']];
        }

        return $results + $this->update($channel, 'price', $body, $bySku);
    }

    /** @param array<string, mixed> $body @param array<string, \App\Models\Inventory\Listing> $bySku @return array<int, ?string> */
    private function update(Channel $channel, string $what, array $body, array $bySku): array
    {
        if ($body === []) {
            return [];
        }
        $results = [];
        // An object, also when every SKU is a number.
        $answer = $this->post($channel, '/listings/v3/update/'.$what, (object) $body)->json();
        foreach ($bySku as $sku => $listing) {
            $line = $answer[$sku] ?? null;
            $reason = $line['errors'][0]['description'] ?? $line['attribute_errors'][0]['description'] ?? 'Flipkart did not confirm this listing.';
            $results[$listing->id] = in_array(strtolower((string) ($line['status'] ?? '')), ['success', 'warning'], true) ? null : Str::limit((string) $reason, 200);
        }

        return $results;
    }

    /** The cursor is "step" or "step|address of the next page". */
    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        [$step, $next] = array_pad(explode('|', $cursor ?? '0', 2), 2, null);
        $step = (int) $step;
        if ($next !== null) {
            $answer = $this->withToken($channel, fn (string $token): Response => $this->http()->withToken($token)->get($this->sameHost($next)));
        } else {
            // Orders that wait for dispatch can be older than the last look: their state changes without a date to ask by.
            $from = $step === 0 ? $since->min(now()->subDays(7)) : $since;
            $dates = ['from' => self::utc($from), 'to' => self::utc(now())];
            $answer = $this->post($channel, '/v3/shipments/filter/', ['filter' => self::STEPS[$step] + [$step === 2 ? 'cancellationDate' : 'orderDate' => $dates], 'pagination' => ['pageSize' => 20]]);
        }
        $orders = [];
        foreach ($answer->json('shipments') ?? [] as $shipment) {
            foreach ($shipment['orderItems'] ?? [] as $l) {
                $id = (string) $l['orderId'];
                $status = match ($l['status'] ?? '') {
                    'CANCELLED' => Order::CANCELLED, 'SHIPPED', 'DELIVERED', 'PICKUP_COMPLETE' => Order::SHIPPED, 'RETURN_REQUESTED', 'RETURNED' => Order::RETURNED, default => Order::OPEN,
                };
                $orders[$id] ??= ['id' => $id, 'number' => $id, 'status' => $status, 'currency' => 'INR', 'ordered_at' => CarbonImmutable::parse($l['orderDate'], 'Asia/Kolkata'), 'lines' => []];
                $quantity = (int) $l['quantity'];
                $orders[$id]['lines'][] = ['id' => (string) $l['orderItemId'], 'sku' => (string) $l['sku'], 'title' => (string) ($l['title'] ?? $l['sku']), 'quantity' => $quantity, 'status' => $status,
                    'price_minor' => $quantity > 0 ? intdiv(self::minor($l['priceComponents']['totalPrice'] ?? $l['priceComponents']['sellingPrice'] ?? 0), $quantity) : 0];
            }
        }
        $page = $answer->json('hasMore') ? (string) $answer->json('nextPageUrl') : '';
        $cursor = $page !== '' ? $step.'|'.$page : ($step + 1 < count(self::STEPS) ? (string) ($step + 1) : null);

        return [array_values($orders), $cursor];
    }

    protected function newToken(Channel $channel): array
    {
        $keys = $channel->credentials;
        try {
            $answer = $this->ask(fn (): Response => $this->http()->withBasicAuth((string) ($keys['client_id'] ?? ''), (string) ($keys['client_secret'] ?? ''))
                ->get(config('inventory.flipkart.token_url'), ['grant_type' => 'client_credentials', 'scope' => 'Seller_Api']));
        } catch (ConnectorFailed $e) {
            throw $e->why === ConnectorFailed::REFUSED ? ConnectorFailed::keys('Flipkart did not accept the application ID or secret.') : $e;
        }

        return [(string) $answer->json('access_token'), (int) $answer->json('expires_in', 3600)];
    }

    private function post(Channel $channel, string $path, array|object $body): Response
    {
        return $this->withToken($channel, fn (string $token): Response => $this->http()->withToken($token)->withBody(json_encode($body, JSON_THROW_ON_ERROR), 'application/json; charset=utf-8')->post(config('inventory.flipkart.base_url').$path));
    }

    /** The next page comes as an address in the answer: the token only ever goes to Flipkart. */
    private function sameHost(string $next): string
    {
        $base = (string) config('inventory.flipkart.base_url');
        if (str_starts_with($next, '/')) {
            return (str_starts_with($next, '/sellers/') ? Str::before($base, '/sellers') : $base).$next;
        }
        $host = parse_url($next, PHP_URL_HOST);
        if (parse_url($next, PHP_URL_SCHEME) !== 'https' || $host !== parse_url($base, PHP_URL_HOST)) {
            throw ConnectorFailed::refused('Flipkart gave an unexpected address for the next page of orders.');
        }

        return $next;
    }
}

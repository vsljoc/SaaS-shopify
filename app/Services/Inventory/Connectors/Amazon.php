<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** Amazon's Selling Partner API, with the seller's own private app. Only items the seller ships. */
final class Amazon extends HttpConnector
{
    /** The channel of items the seller ships; others are Amazon's own warehouses. */
    private const MERCHANT = 'DEFAULT';

    protected function label(): string
    {
        return 'Amazon';
    }

    public function check(Channel $channel): array
    {
        $this->get($channel, $this->items($channel), ['marketplaceIds' => $this->store($channel)[0], 'pageSize' => 1]);
        $store = (string) $channel->credentials['store'];

        return ['name' => 'Amazon '.$store, 'account' => $channel->credentials['seller_id'].':'.$store, 'settings' => ['currency' => ['IN' => 'INR', 'AE' => 'AED', 'UK' => 'GBP', 'DE' => 'EUR', 'US' => 'USD', 'CA' => 'CAD', 'AU' => 'AUD', 'SG' => 'SGD'][$store] ?? 'INR']];
    }

    public function listings(Channel $channel, ?string $cursor): array
    {
        $answer = $this->get($channel, $this->items($channel), array_filter([
            'marketplaceIds' => $this->store($channel)[0], 'includedData' => 'summaries,fulfillmentAvailability,attributes,offers', 'pageSize' => 20, 'pageToken' => $cursor,
        ]));
        $rows = [];
        foreach ($answer->json('items') ?? [] as $item) {
            $stock = collect($item['fulfillmentAvailability'] ?? []);
            $own = $stock->firstWhere('fulfillmentChannelCode', self::MERCHANT);
            $rows[] = [
                'external_id' => (string) $item['sku'], 'sku' => (string) $item['sku'], 'title' => (string) ($item['summaries'][0]['itemName'] ?? $item['sku']),
                'quantity' => $own ? (int) ($own['quantity'] ?? 0) : ($stock->isEmpty() ? null : (int) $stock->sum('quantity')),
                'fulfilled_by_channel' => $own === null && $stock->isNotEmpty(), 'meta' => array_filter(['asin' => $item['summaries'][0]['asin'] ?? null] + $this->priceNotes($channel, $item)), 'price' => $this->shownPrice($channel, $item),
            ];
        }

        return [$rows, $answer->json('pagination.nextToken')];
    }

    public function batch(): int
    {
        return 20;
    }

    /** The seller's own price for everybody; prices for business buyers stand next to it. @return array<string, mixed> */
    private function offer(Channel $channel, array $item): array
    {
        $market = $this->store($channel)[0];

        return collect($item['attributes']['purchasable_offer'] ?? [])->first(static fn (array $o): bool => ($o['marketplace_id'] ?? $market) === $market && ($o['audience'] ?? 'ALL') === 'ALL') ?? [];
    }

    private function shownPrice(Channel $channel, array $item): ?array
    {
        $offer = $this->offer($channel, $item);
        $currency = (string) $channel->setting('currency', 'INR');
        if (isset($offer['our_price'][0]['schedule'][0]['value_with_tax'])) {
            return self::price($offer['our_price'][0]['schedule'][0]['value_with_tax'], $offer['currency'] ?? $currency);
        }
        $market = $this->store($channel)[0];
        $live = collect($item['offers'] ?? [])->first(static fn (array $o): bool => ($o['marketplaceId'] ?? $market) === $market && ($o['offerType'] ?? 'B2C') === 'B2C');

        return self::price($live['price']['amount'] ?? 0, $live['price']['currencyCode'] ?? $live['price']['currency'] ?? $currency);
    }

    /** In India no price may be above the MRP; and a sale that runs now. @return array<string, ?int> */
    private function priceNotes(Channel $channel, array $item): array
    {
        $offer = $this->offer($channel, $item);
        $sale = collect($offer['discounted_price'][0]['schedule'] ?? [])->first(static fn (array $s): bool => (! isset($s['start_at']) || CarbonImmutable::parse($s['start_at'])->isPast()) && (! isset($s['end_at']) || CarbonImmutable::parse($s['end_at'])->endOfDay()->isFuture()));

        return ['mrp' => self::minor($offer['maximum_retail_price'][0]['schedule'][0]['value_with_tax'] ?? $item['attributes']['maximum_retail_price'][0]['value_with_tax'] ?? 0), 'sale' => self::minor($sale['value_with_tax'] ?? 0)];
    }

    public function send(Channel $channel, array $updates): array
    {
        return $this->patchEach($channel, $updates, static fn (int $quantity): array => ['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => self::MERCHANT, 'quantity' => $quantity]]], 'stock');
    }

    public function priceBatch(): int
    {
        return 20;
    }

    /** "merge" changes only what is named: sale prices, limits and business prices stay. */
    public function sendPrices(Channel $channel, array $updates): array
    {
        return $this->patchEach($channel, $updates, fn (int $minor, string $currency): array => ['op' => 'merge', 'path' => '/attributes/purchasable_offer', 'value' => [[
            'currency' => $currency, 'audience' => 'ALL', 'marketplace_id' => $this->store($channel)[0], 'our_price' => [['schedule' => [['value_with_tax' => $minor / 100]]]],
        ]]], 'price');
    }

    /** One request per item; Amazon allows five a second. @param callable(int, string): array $patch */
    private function patchEach(Channel $channel, array $updates, callable $patch, string $what): array
    {
        $results = [];
        foreach ($updates as $i => $update) {
            [$listing, $value] = $update;
            if ($i > 0) {
                Sleep::for(220)->milliseconds();
            }
            try {
                $answer = $this->withToken($channel, fn (string $token): Response => $this->http()->withHeaders(['x-amz-access-token' => $token])
                    ->withQueryParameters(['marketplaceIds' => $this->store($channel)[0]])
                    ->patch($this->store($channel)[1].$this->items($channel).'/'.rawurlencode($listing->external_id), ['productType' => 'PRODUCT', 'patches' => [$patch($value, $update[2] ?? '')]]));
                $issue = collect($answer->json('issues') ?? [])->firstWhere('severity', 'ERROR');
                $results[$listing->id] = $answer->json('status') === 'INVALID' ? Str::limit((string) ($issue['message'] ?? 'Amazon did not accept the '.$what.'.'), 200) : null;
            } catch (ConnectorFailed $e) {
                if ($e->why === ConnectorFailed::REFUSED) {
                    $results[$listing->id] = $e->getMessage();
                } elseif ($results === []) {
                    throw $e;
                } else {
                    break; // What was accepted counts; the rest follows with the next run.
                }
            }
        }

        return $results;
    }

    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        $answer = $this->get($channel, '/orders/2026-01-01/orders', array_filter([
            'lastUpdatedAfter' => self::utc($since), 'marketplaceIds' => $this->store($channel)[0], 'fulfilledBy' => 'MERCHANT',
            'includedData' => 'FULFILLMENT,CANCELLATION', 'maxResultsPerPage' => 100, 'paginationToken' => $cursor,
        ]));
        $orders = [];
        foreach ($answer->json('orders') ?? [] as $o) {
            $lines = $o['orderItems'] ?? [];
            $orders[] = [
                'id' => (string) $o['orderId'], 'number' => (string) $o['orderId'], 'ordered_at' => CarbonImmutable::parse($o['createdTime']),
                'currency' => (string) ($lines[0]['product']['price']['unitPrice']['currencyCode'] ?? $channel->setting('currency', 'INR')),
                // Amazon already holds the pieces of a pending order back, so it counts as a sale.
                'status' => match ($o['fulfillment']['fulfillmentStatus'] ?? '') {
                    'PENDING_AVAILABILITY' => Order::WAITING, 'CANCELLED' => Order::CANCELLED, 'SHIPPED' => Order::SHIPPED, default => Order::OPEN,
                },
                'lines' => array_map(static fn (array $l): array => [
                    'id' => (string) $l['orderItemId'], 'sku' => (string) ($l['product']['sellerSku'] ?? ''), 'title' => (string) ($l['product']['title'] ?? $l['product']['sellerSku'] ?? ''), 'quantity' => (int) $l['quantityOrdered'],
                    'cancelled' => isset($l['cancellation']['cancellationExecution']) ? (int) $l['quantityOrdered'] : 0, 'price_minor' => self::minor($l['product']['price']['unitPrice']['amount'] ?? 0),
                ], $lines),
            ];
        }

        return [$orders, $answer->json('pagination.nextToken')];
    }

    protected function newToken(Channel $channel): array
    {
        $keys = $channel->credentials;
        try {
            $answer = $this->ask(fn (): Response => $this->http()->asForm()->post(config('inventory.amazon.token_url'), [
                'grant_type' => 'refresh_token', 'refresh_token' => $keys['refresh_token'] ?? '', 'client_id' => $keys['client_id'] ?? '', 'client_secret' => $keys['client_secret'] ?? '',
            ]));
        } catch (ConnectorFailed $e) {
            // Amazon answers 400 to a wrong or withdrawn key.
            throw $e->why === ConnectorFailed::REFUSED ? ConnectorFailed::keys('Amazon did not accept the client ID, secret or refresh token.') : $e;
        }

        return [(string) $answer->json('access_token'), (int) $answer->json('expires_in', 3600)];
    }

    private function get(Channel $channel, string $path, array $query): Response
    {
        return $this->withToken($channel, fn (string $token): Response => $this->http()->withHeaders(['x-amz-access-token' => $token])->get($this->store($channel)[1].$path, $query));
    }

    private function items(Channel $channel): string
    {
        return '/listings/2021-08-01/items/'.rawurlencode((string) ($channel->credentials['seller_id'] ?? ''));
    }

    /** @return array{0: string, 1: string} marketplace id and API address */
    private function store(Channel $channel): array
    {
        return config('inventory.amazon.stores.'.($channel->credentials['store'] ?? '')) ?? throw ConnectorFailed::refused('Choose an Amazon store.');
    }
}

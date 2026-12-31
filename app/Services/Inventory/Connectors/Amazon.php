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
            'marketplaceIds' => $this->store($channel)[0], 'includedData' => 'summaries,fulfillmentAvailability', 'pageSize' => 20, 'pageToken' => $cursor,
        ]));
        $rows = [];
        foreach ($answer->json('items') ?? [] as $item) {
            $stock = collect($item['fulfillmentAvailability'] ?? []);
            $own = $stock->firstWhere('fulfillmentChannelCode', self::MERCHANT);
            $rows[] = [
                'external_id' => (string) $item['sku'], 'sku' => (string) $item['sku'], 'title' => (string) ($item['summaries'][0]['itemName'] ?? $item['sku']),
                'quantity' => $own ? (int) ($own['quantity'] ?? 0) : ($stock->isEmpty() ? null : (int) $stock->sum('quantity')),
                'fulfilled_by_channel' => $own === null && $stock->isNotEmpty(), 'meta' => array_filter(['asin' => $item['summaries'][0]['asin'] ?? null]),
            ];
        }

        return [$rows, $answer->json('pagination.nextToken')];
    }

    public function batch(): int
    {
        return 20;
    }

    /** One request per item; Amazon allows five a second. */
    public function send(Channel $channel, array $updates): array
    {
        $results = [];
        foreach ($updates as $i => [$listing, $quantity]) {
            if ($i > 0) {
                Sleep::for(220)->milliseconds();
            }
            try {
                $answer = $this->withToken($channel, fn (string $token): Response => $this->http()->withHeaders(['x-amz-access-token' => $token])
                    ->withQueryParameters(['marketplaceIds' => $this->store($channel)[0]])
                    ->patch($this->store($channel)[1].$this->items($channel).'/'.rawurlencode($listing->external_id), ['productType' => 'PRODUCT', 'patches' => [[
                        'op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => self::MERCHANT, 'quantity' => $quantity]],
                    ]]]));
                $issue = collect($answer->json('issues') ?? [])->firstWhere('severity', 'ERROR');
                $results[$listing->id] = $answer->json('status') === 'INVALID' ? Str::limit((string) ($issue['message'] ?? 'Amazon did not accept the stock.'), 200) : null;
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

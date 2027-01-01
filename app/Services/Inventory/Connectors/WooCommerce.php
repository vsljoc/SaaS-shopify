<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use App\Services\Calendar\Webhooks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** WooCommerce's REST API v3 on the seller's own WordPress site. */
final class WooCommerce extends HttpConnector
{
    private const PAGE = 50;

    public function __construct(private readonly Webhooks $addresses) {}

    protected function label(): string
    {
        return 'WooCommerce';
    }

    public function check(Channel $channel): array
    {
        $this->get($channel, 'products', ['per_page' => 1]);
        $url = $this->base($channel);

        return ['name' => (string) parse_url($url, PHP_URL_HOST), 'account' => Str::lower(preg_replace('#^https?://(www\.)?#i', '', $url)), 'settings' => array_filter(['currency' => $this->currency($channel)])];
    }

    /** The money of the shop; null when it does not say. */
    private function currency(Channel $channel): ?string
    {
        foreach (['data/currencies/current' => 'code', 'settings/general/woocommerce_currency' => 'value'] as $path => $field) {
            try {
                $code = (string) $this->get($channel, $path, ['_fields' => $field])->json($field);
                if (preg_match('/^[A-Z]{3}$/', $code)) {
                    return $code;
                }
            } catch (ConnectorFailed $e) {
                // Older shops do not know the first address, and some keys may not read the second.
                $e->why === ConnectorFailed::LATER ? throw $e : null;
            }
        }

        return null;
    }

    /** The regular price; a sale price only counts while it is lower. @return array{price: ?array{minor: int, currency: string}} */
    private function shownPrice(Channel $channel, array $p): array
    {
        return ['price' => self::price($p['regular_price'] ?? 0, $channel->setting('currency', 'INR'))];
    }

    private static function sale(array $p): array
    {
        $sale = self::minor($p['sale_price'] ?? 0);

        return $sale > 0 && $sale === self::minor($p['price'] ?? 0) && $sale < self::minor($p['regular_price'] ?? 0) ? ['sale' => $sale] : [];
    }

    /** Products page by page; the sizes and colours of a product are its variations. */
    public function listings(Channel $channel, ?string $cursor): array
    {
        $page = max(1, (int) $cursor);
        if ($page === 1 && $channel->setting('currency') === null && ($currency = $this->currency($channel))) {
            $channel->settings = ['currency' => $currency] + ($channel->settings ?? []);
        }
        // Few per page: every product with variations needs one more request.
        $answer = $this->get($channel, 'products', ['per_page' => 20, 'page' => $page, 'orderby' => 'id', 'order' => 'asc', '_fields' => 'id,name,sku,type,manage_stock,stock_quantity,price,regular_price,sale_price']);
        $rows = [];
        foreach ($answer->json() ?? [] as $p) {
            $byProduct = $p['manage_stock'] === true;
            if ($p['type'] === 'variable' && ! $byProduct) {
                for ($v = 1; $v !== null; $v = $this->more($variations, $v)) {
                    $variations = $this->get($channel, 'products/'.$p['id'].'/variations', ['per_page' => self::PAGE, 'page' => $v, '_fields' => 'id,sku,manage_stock,stock_quantity,attributes,price,regular_price,sale_price']);
                    foreach ($variations->json() ?? [] as $x) {
                        $rows[] = ['external_id' => 'v:'.$p['id'].':'.$x['id'], 'sku' => (string) $x['sku'], 'quantity' => $x['manage_stock'] === true ? (int) $x['stock_quantity'] : null,
                            'title' => trim($p['name'].' · '.implode(' / ', array_filter(array_column($x['attributes'] ?? [], 'option'))), ' ·'), 'meta' => ['product' => $p['id'], 'variation' => $x['id']] + self::sale($x)] + $this->shownPrice($channel, $x);
                    }
                }
            } elseif (in_array($p['type'], ['simple', 'variable'], true)) {
                $rows[] = ['external_id' => 'p:'.$p['id'], 'sku' => (string) $p['sku'], 'quantity' => $byProduct ? (int) $p['stock_quantity'] : null, 'title' => (string) $p['name'],
                    // Its sizes share the stock, but each has a price of its own.
                    'meta' => ['product' => $p['id']] + ($p['type'] === 'variable' ? ['several_prices' => true] : self::sale($p))] + ($p['type'] === 'variable' ? ['price' => null] : $this->shownPrice($channel, $p));
            }
        }
        $next = $this->more($answer, $page);

        return [$rows, $next === null ? null : (string) $next];
    }

    public function batch(): int
    {
        return 50;
    }

    public function send(Channel $channel, array $updates): array
    {
        return $this->update($channel, $updates, static fn (int $quantity): array => ['manage_stock' => true, 'stock_quantity' => $quantity]);
    }

    public function priceBatch(): int
    {
        return 50;
    }

    public function sendPrices(Channel $channel, array $updates): array
    {
        return $this->update($channel, $updates, static fn (int $minor): array => ['regular_price' => self::decimal($minor)]);
    }

    /** @param callable(int): array<string, mixed> $fields what is set, from the number */
    private function update(Channel $channel, array $updates, callable $fields): array
    {
        // Products in one list; the variations of each product in a list of their own.
        $lists = [];
        foreach ($updates as [$listing, $value]) {
            $variation = $listing->meta['variation'] ?? null;
            $lists[$variation ? 'products/'.$listing->meta['product'].'/variations/batch' : 'products/batch'][] = [$listing, ['id' => $variation ?? $listing->meta['product']] + $fields($value)];
        }
        $results = [];
        foreach ($lists as $path => $list) {
            $answer = $this->ask(fn (): Response => $this->client($channel)->post($this->url($channel, $path), ['update' => array_column($list, 1)]));
            $byId = collect($answer->json('update') ?? [])->keyBy('id');
            foreach ($list as [$listing, $body]) {
                $line = $byId->get($body['id']);
                $results[$listing->id] = $line === null ? 'WooCommerce did not confirm this product.' : (isset($line['error']) ? Str::limit(strip_tags((string) ($line['error']['message'] ?? 'Refused')), 200) : null);
            }
        }

        return $results;
    }

    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        $page = max(1, (int) $cursor);
        $answer = $this->get($channel, 'orders', ['per_page' => self::PAGE, 'page' => $page, 'modified_after' => gmdate('Y-m-d\TH:i:s', $since->getTimestamp()), 'dates_are_gmt' => 'true',
            'order' => 'asc', '_fields' => 'id,number,status,currency,date_created_gmt,line_items']);
        $orders = [];
        foreach ($answer->json() ?? [] as $o) {
            $orders[] = [
                'id' => (string) $o['id'], 'number' => '#'.$o['number'], 'currency' => (string) $o['currency'], 'ordered_at' => CarbonImmutable::parse($o['date_created_gmt'], 'UTC'),
                'status' => match ($o['status']) {
                    'pending', 'checkout-draft' => Order::WAITING, 'cancelled', 'failed', 'trash' => Order::CANCELLED, 'refunded' => Order::RETURNED, 'completed' => Order::SHIPPED, default => Order::OPEN,
                },
                'lines' => array_map(static fn (array $l): array => [
                    'id' => (string) $l['id'], 'listings' => $l['variation_id'] ? ['v:'.$l['product_id'].':'.$l['variation_id'], 'p:'.$l['product_id']] : ['p:'.$l['product_id']],
                    'sku' => (string) ($l['sku'] ?? ''), 'title' => (string) $l['name'], 'quantity' => (int) $l['quantity'], 'price_minor' => $l['quantity'] > 0 ? intdiv(self::minor($l['total']), (int) $l['quantity']) : 0,
                ], $o['line_items'] ?? []),
            ];
        }
        $next = $this->more($answer, $page);

        return [$orders, $next === null ? null : (string) $next];
    }

    private function get(Channel $channel, string $path, array $query): Response
    {
        $answer = $this->ask(fn (): Response => $this->client($channel)->get($this->url($channel, $path), $query));
        if (! is_array($answer->json())) {
            throw ConnectorFailed::refused('This address does not answer like a WooCommerce shop. Check it, and that permalinks are not set to "Plain" in WordPress.');
        }

        return $answer;
    }

    private function more(Response $answer, int $page): ?int
    {
        return $page < (int) $answer->header('X-WP-TotalPages') ? $page + 1 : null;
    }

    private function client(Channel $channel): \Illuminate\Http\Client\PendingRequest
    {
        try {
            // The seller types this address: it must be on the internet, not inside our network, also after a DNS change.
            [$host, $ip, $port] = $this->addresses->target($this->base($channel));
        } catch (ValidationException) {
            // Also when the name cannot be looked up for a moment, so it is tried again.
            throw ConnectorFailed::later('This shop address could not be reached. It must be the https address of a shop on the internet, like https://my-shop.com.');
        }

        return $this->http()->withBasicAuth((string) ($channel->credentials['client_id'] ?? ''), (string) ($channel->credentials['client_secret'] ?? ''))
            ->withOptions(['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip]]]);
    }

    private function base(Channel $channel): string
    {
        return rtrim((string) ($channel->credentials['url'] ?? ''), '/');
    }

    private function url(Channel $channel, string $path): string
    {
        return $this->base($channel).'/wp-json/wc/v3/'.$path;
    }
}

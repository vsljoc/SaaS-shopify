<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Etsy's Open API v3. Etsy has no number 0 for a whole listing: when nothing is left we take the listing off sale
 * (meta "paused") and put it back when there is stock again. A listing that sold out at Etsy itself is not put back by
 * us, because Etsy takes its listing fee for that.
 */
final class Etsy extends SignInConnector
{
    private const SCOPES = 'shops_r listings_r listings_w transactions_r';

    /** Listings are read in these three steps. Of the switched-off ones only those we switched off ourselves count. */
    private const STATES = ['active', 'sold_out', 'inactive'];

    private const PAGE = 100;

    protected function kind(): string
    {
        return 'etsy';
    }

    protected function label(): string
    {
        return 'Etsy';
    }

    // ---- Signing in ---------------------------------------------------------------------------

    public function signInUrl(string $state, string $proof, string $back): string
    {
        return config('inventory.etsy.sign_in_url').'?'.http_build_query(['response_type' => 'code', 'client_id' => $this->app()['client_id'], 'redirect_uri' => $back, 'scope' => self::SCOPES, 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $proof, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'], '', '&', PHP_QUERY_RFC3986);
    }

    public function access(array $answer, string $proof, string $back): array
    {
        $given = $this->tokens(fn (): Response => $this->tokenAddress(['grant_type' => 'authorization_code', 'client_id' => $this->app()['client_id'], 'redirect_uri' => $back, 'code' => (string) $answer['code'], 'code_verifier' => $proof]));

        return ['credentials' => ['refresh_token' => (string) $given->json('refresh_token')], 'token' => (string) $given->json('access_token'), 'seconds' => (int) $given->json('expires_in', 3600)];
    }

    public function tryApp(array $keys): void
    {
        try {
            parent::ask(fn (): Response => $this->http()->withHeaders(['x-api-key' => $keys['client_id'].':'.$keys['client_secret']])->get(config('inventory.etsy.api_url').'/application/openapi-ping'));
        } catch (ConnectorFailed $e) {
            throw $e->why === ConnectorFailed::LATER ? $e : ConnectorFailed::refused('Etsy does not know this keystring and shared secret together, or the app is not approved yet.');
        }
    }

    protected function newToken(Channel $channel): array
    {
        $given = $this->tokens(fn (): Response => $this->tokenAddress(['grant_type' => 'refresh_token', 'client_id' => $this->app()['client_id'], 'refresh_token' => (string) ($channel->credentials['refresh_token'] ?? '')]));
        // Each refresh token works once: the new one is saved together with the token (HttpConnector::token).
        $channel->credentials = ['refresh_token' => (string) $given->json('refresh_token')] + ($channel->credentials ?? []);

        return [(string) $given->json('access_token'), (int) $given->json('expires_in', 3600)];
    }

    private function tokenAddress(array $form): Response
    {
        return $this->http()->asForm()->post(config('inventory.etsy.api_url').'/public/oauth/token', $form);
    }

    /** A complaint about our own app is not the seller's to fix. */
    protected function ask(callable $ask): Response
    {
        return parent::ask(function () use ($ask): Response {
            $answer = $ask();
            if (in_array($answer->status(), [401, 403], true) && $this->apps->ready('etsy') && preg_match('/api[ _-]?key|shared secret/i', (string) $answer->json('error'))) {
                $this->apps->refused('etsy');
                throw ConnectorFailed::later('Etsy does not know this platform right now. That is ours to fix: we try again by ourselves.');
            }
            if ($answer->successful()) {
                $this->apps->accepted('etsy'); // Etsy names our app in every request, so the first good answer ends the warning.
            }

            return $answer;
        });
    }

    protected function reason(Response $response): string
    {
        $text = $response->json('error');

        return is_string($text) && $text !== '' ? ': '.rtrim(Str::limit(strip_tags($text), 160), '.') : '';
    }

    // ---- Listings -----------------------------------------------------------------------------

    public function check(Channel $channel): array
    {
        $shop = (string) $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/users/me'))->json('shop_id');
        if ($shop === '' || $shop === '0') {
            throw ConnectorFailed::refused('This Etsy account has no shop. Sign in with the account you sell with.');
        }
        $about = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/shops/'.$shop));

        return ['name' => (string) ($about->json('shop_name') ?: 'Etsy'), 'account' => $shop, 'settings' => ['currency' => (string) ($about->json('currency_code') ?: 'USD')]];
    }

    /** The cursor is "step|how many were read". */
    public function listings(Channel $channel, ?string $cursor): array
    {
        [$step, $offset] = array_map('intval', explode('|', $cursor ?? '0|0', 2));
        $state = self::STATES[$step];
        $answer = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/shops/'.$channel->setting('account').'/listings',
            ['state' => $state, 'limit' => self::PAGE, 'offset' => $offset, 'includes' => 'Inventory']));
        $found = $answer->json('results') ?? [];
        $rows = [];
        foreach ($found as $listing) {
            // Files to download never run out.
            if (($listing['listing_type'] ?? 'physical') !== 'download') {
                array_push($rows, ...$this->rows($listing, $state));
            }
        }
        if ($state === 'inactive') {
            $ours = Listing::query()->where('channel_id', $channel->id)->whereIn('external_id', array_column($rows, 'external_id'))->get(['external_id', 'meta'])
                ->filter(static fn (Listing $l): bool => (bool) ($l->meta['paused'] ?? false))->pluck('external_id')->flip();
            $rows = array_values(array_filter($rows, static fn (array $row): bool => $ours->has($row['external_id'])));
        }
        $read = $offset + count($found);
        $next = $found !== [] && $read < (int) $answer->json('count') ? $step.'|'.$read : ($step + 1 < count(self::STATES) ? ($step + 1).'|0' : null);

        return [$rows, $next];
    }

    /** One row for each SKU of a listing: Etsy wants one number for variations that share one. */
    private function rows(array $listing, string $state): array
    {
        $products = self::products($listing);
        $many = count($products) > 1;
        $rows = [];
        foreach ($products as $product) {
            $sku = (string) ($product['sku'] ?? '');
            $id = self::ids((string) $listing['listing_id'], $many, $product)[0];
            $values = implode(', ', array_merge(...array_column($product['property_values'] ?? [], 'values')));
            $price = self::offering($product)['price'] ?? [];
            $row = ['price' => self::price(($price['amount'] ?? 0) / max(1, $price['divisor'] ?? 100), $price['currency_code'] ?? null),
                'external_id' => $id, 'sku' => $sku, 'title' => (string) $listing['title'].($many && $values !== '' ? ' · '.$values : ''),
                'quantity' => $state === 'active' ? (int) (self::offering($product)['quantity'] ?? 0) : 0, 'meta' => $state === 'inactive' ? ['paused' => true] : [],
            ];
            if (isset($rows[$id])) {
                // Sizes that share a SKU but not the price: one price for all would be wrong.
                $row = ($row['price'] !== $rows[$id]['price'] ? ['price' => null, 'meta' => ['several_prices' => true] + $rows[$id]['meta']] : []) + ['title' => (string) $listing['title']] + $rows[$id];
            }
            $rows[$id] = $row;
        }

        return array_values($rows);
    }

    // ---- Stock --------------------------------------------------------------------------------

    public function batch(): int
    {
        return 20;
    }

    public function send(Channel $channel, array $updates): array
    {
        return $this->byListing($updates, fn (string $id, array $some): array => $this->set($channel, $id, $some));
    }

    public function priceBatch(): int
    {
        return 20;
    }

    public function sendPrices(Channel $channel, array $updates): array
    {
        return $this->byListing($updates, fn (string $id, array $some): array => $this->setPrices($channel, $id, $some));
    }

    /** @param callable(string, array): array<int, ?string> $set */
    private function byListing(array $updates, callable $set): array
    {
        $byListing = [];
        foreach ($updates as $update) {
            $byListing[Str::before($update[0]->external_id, '/')][] = $update;
        }
        $results = [];
        foreach ($byListing as $id => $some) {
            try {
                $results += $set((string) $id, $some);
            } catch (ConnectorFailed $e) {
                if ($e->why !== ConnectorFailed::REFUSED) {
                    throw $e;
                }
                foreach ($some as [$listing]) {
                    $results[$listing->id] = $e->getMessage();
                }
            }
        }

        return $results;
    }

    /** Etsy takes the whole stock table of a listing at once, so it is read, changed and sent back. @return array<int, ?string> */
    private function set(Channel $channel, string $id, array $updates): array
    {
        $etsy = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/listings/'.$id, ['includes' => 'Inventory']))->json() ?? [];
        $state = (string) ($etsy['state'] ?? '');
        $products = self::products($etsy);
        $many = count($products) > 1;
        $rows = Listing::query()->where('channel_id', $channel->id)->where(fn ($q) => $q->where('external_id', $id)->orWhere('external_id', 'like', $id.'/%'))->get();
        $paused = $state === 'inactive' && $rows->contains(static fn (Listing $l): bool => (bool) ($l->meta['paused'] ?? false));
        $wanted = [];
        // While it was off sale Etsy kept old numbers of the other variations; ours are newer.
        foreach ($paused ? $rows->whereNotNull('item_id')->whereNotNull('quantity') : [] as $row) {
            $wanted[$row->external_id] = $row->quantity;
        }
        $asked = [];
        foreach ($updates as [$listing, $quantity]) {
            $wanted[$listing->external_id] = $asked[$listing->external_id] = $quantity;
        }
        $numbers = [];
        $met = [];
        foreach ($products as $at => $product) {
            $mine = array_values(array_filter(self::ids($id, $many, $product), static fn (string $key): bool => array_key_exists($key, $wanted)))[0] ?? null;
            $numbers[$at] = $mine !== null ? $wanted[$mine] : (int) (self::offering($product)['quantity'] ?? 0);
            $mine === null ?: $met[$mine] = true;
        }
        $say = static function (?string $why, ?string $gone = null) use ($updates, $met): array {
            $results = [];
            foreach ($updates as [$listing, $quantity]) {
                $results[$listing->id] = ! isset($met[$listing->external_id]) ? 'This variation is not at Etsy any more. Read the listings again.' : ($quantity === 0 ? $gone : $why);
            }

            return $results;
        };
        if (array_sum($numbers) === 0) {
            if ($state === 'active') {
                $this->sale($channel, $id, false, $rows);
            }

            return $say(null);
        }
        if ($state !== 'active' && ! $paused) {
            return $say($state === 'sold_out' ? 'Sold out at Etsy. Renew it there (Etsy takes its listing fee for that); from then on we keep its number right.' : 'This listing is not on sale at Etsy. Switch it on there; from then on we keep its number right.');
        }
        $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->asJson()->put($base.'/listings/'.$id.'/inventory', self::table($etsy['inventory'] ?? [], $products, $numbers)));
        if ($paused) {
            $this->sale($channel, $id, true, $rows);
        }

        return $say(null);
    }

    /** The same table with other prices; its numbers go back as they are. @return array<int, ?string> */
    private function setPrices(Channel $channel, string $id, array $updates): array
    {
        $etsy = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/listings/'.$id, ['includes' => 'Inventory']))->json() ?? [];
        $state = (string) ($etsy['state'] ?? '');
        $products = self::products($etsy);
        $wanted = [];
        $results = [];
        foreach ($updates as [$listing, $minor]) {
            $wanted[$listing->external_id] = $minor;
            $results[$listing->id] = ! in_array($state, ['active', 'inactive'], true) ? 'This listing is not on sale at Etsy. Its price follows once it is.' : 'This variation is not at Etsy any more. Read the listings again.';
        }
        if (! in_array($state, ['active', 'inactive'], true)) {
            return $results;
        }
        $prices = $numbers = $met = [];
        foreach ($products as $at => $product) {
            $offering = self::offering($product);
            $numbers[$at] = (int) ($offering['quantity'] ?? 0);
            $mine = array_values(array_filter(self::ids($id, count($products) > 1, $product), static fn (string $key): bool => isset($wanted[$key])))[0] ?? null;
            $prices[$at] = $mine !== null ? $wanted[$mine] / 100 : ($offering['price']['amount'] ?? 0) / max(1, $offering['price']['divisor'] ?? 100);
            $mine === null ?: $met[$mine] = true;
        }
        if ($met !== []) {
            $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->asJson()->put($base.'/listings/'.$id.'/inventory', self::table($etsy['inventory'] ?? [], $products, $numbers, $prices)));
        }

        return array_replace($results, collect($updates)->filter(static fn (array $u): bool => isset($met[$u[0]->external_id]))->mapWithKeys(static fn (array $u): array => [$u[0]->id => null])->all());
    }

    /** Takes a listing off sale or puts it back, and remembers that it was us. */
    private function sale(Channel $channel, string $id, bool $on, \Illuminate\Support\Collection $rows): void
    {
        $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->asForm()->patch($base.'/shops/'.$channel->setting('account').'/listings/'.$id, ['state' => $on ? 'active' : 'inactive']));
        foreach ($rows as $row) {
            $row->update(['meta' => ($on ? [] : ['paused' => true]) + array_diff_key($row->meta ?? [], ['paused' => true])]);
        }
    }

    /** The table as Etsy wants it back: without its own numbers of rows, prices as decimals. @param ?array<int, float> $prices new ones, for every row */
    private static function table(array $inventory, array $products, array $numbers, ?array $prices = null): array
    {
        $rows = [];
        foreach ($products as $at => $product) {
            $offering = self::offering($product);
            $price = $offering['price'] ?? [];
            $values = array_map(static fn (array $v): array => array_intersect_key($v, array_flip(['property_id', 'value_ids', 'scale_id', 'property_name', 'values'])), $product['property_values'] ?? []);
            $rows[] = ['sku' => (string) ($product['sku'] ?? ''), 'property_values' => $values, 'offerings' => [[
                'price' => $prices[$at] ?? ($price['amount'] ?? 0) / max(1, $price['divisor'] ?? 100), 'quantity' => $numbers[$at], 'is_enabled' => (bool) ($offering['is_enabled'] ?? true),
            ] + (isset($offering['readiness_state_id']) ? ['readiness_state_id' => $offering['readiness_state_id']] : [])]];
        }
        $on = static fn (string $what): array => array_values($inventory[$what.'_on_property'] ?? []);

        return ['products' => $rows, 'price_on_property' => $prices === null ? $on('price') : self::dependsOn($products, $prices, $on('price'), $on('sku')), 'quantity_on_property' => self::dependsOn($products, $numbers, $on('quantity'), $on('sku')),
            'sku_on_property' => $on('sku'), 'readiness_state_on_property' => $on('readiness_state')];
    }

    /** Etsy takes different numbers or prices only when it is told which properties (colour, size) they depend on. @return list<int> */
    private static function dependsOn(array $products, array $numbers, array $now, array $sku): array
    {
        $all = array_values(array_unique(array_merge(...array_map(static fn (array $p): array => array_column($p['property_values'] ?? [], 'property_id'), $products))));
        foreach ([$now, array_values(array_unique([...$now, ...$sku]))] as $properties) {
            $seen = [];
            foreach ($products as $at => $product) {
                $seen[json_encode(array_map(static fn (array $v): array => $v['value_ids'] ?? [], array_values(array_filter($product['property_values'] ?? [], static fn (array $v): bool => in_array($v['property_id'], $properties, true)))))][(string) $numbers[$at]] = true;
            }
            if (max(array_map('count', $seen)) === 1) {
                return $properties;
            }
        }

        return $all;
    }

    /** @return list<array<string, mixed>> */
    private static function products(array $listing): array
    {
        return array_values(array_filter($listing['inventory']['products'] ?? [], static fn (array $p): bool => ! ($p['is_deleted'] ?? false)));
    }

    private static function offering(array $product): array
    {
        $offerings = array_values(array_filter($product['offerings'] ?? [], static fn (array $o): bool => ! ($o['is_deleted'] ?? false)));

        return $offerings[0] ?? [];
    }

    /** The names a product of a listing can have here, the usual one first. Numbers Etsy gives to products change, so they are not used. @return non-empty-list<string> */
    private static function ids(string $listing, bool $many, array $product): array
    {
        $sku = (string) ($product['sku'] ?? '');
        $values = array_map('strval', array_merge(...array_map(static fn (array $v): array => $v['value_ids'] ?? [], array_values($product['property_values'] ?? []))));
        sort($values);

        return $many ? array_values(array_filter([$sku !== '' ? $listing.'/'.$sku : null, $values !== [] ? $listing.'/#'.implode('-', $values) : null, $listing])) : [$listing];
    }

    // ---- Orders -------------------------------------------------------------------------------

    /** The cursor is how many were read, oldest change first. */
    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array
    {
        $answer = $this->call($channel, fn (PendingRequest $http, string $base): Response => $http->get($base.'/shops/'.$channel->setting('account').'/receipts',
            ['min_last_modified' => $since->getTimestamp(), 'sort_on' => 'updated', 'sort_order' => 'asc', 'limit' => self::PAGE, 'offset' => (int) $cursor]));
        $found = $answer->json('results') ?? [];
        $orders = [];
        foreach ($found as $o) {
            $sent = (bool) ($o['is_shipped'] ?? false);
            $status = match (mb_strtolower((string) ($o['status'] ?? ''))) {
                'canceled', 'cancelled' => Order::CANCELLED,
                'fully refunded' => $sent ? Order::RETURNED : Order::CANCELLED,
                default => $sent ? Order::SHIPPED : (($o['is_paid'] ?? true) ? Order::OPEN : Order::WAITING),
            };
            $lines = [];
            foreach ($o['transactions'] ?? [] as $l) {
                if ($l['is_digital'] ?? false) {
                    continue;
                }
                $price = $l['price'] ?? [];
                $sku = (string) ($l['sku'] ?? '');
                $what = ['sku' => $sku, 'property_values' => array_map(static fn (array $v): array => ['value_ids' => array_filter([$v['value_id'] ?? null])], $l['variations'] ?? [])];
                $lines[] = ['id' => (string) $l['transaction_id'], 'listings' => self::ids((string) ($l['listing_id'] ?? ''), true, $what), 'sku' => $sku, 'title' => (string) ($l['title'] ?? $sku), 'quantity' => (int) $l['quantity'],
                    'price_minor' => (int) round(($price['amount'] ?? 0) / max(1, $price['divisor'] ?? 100) * 100)];
            }
            if ($lines !== []) {
                $orders[] = ['id' => (string) $o['receipt_id'], 'number' => (string) $o['receipt_id'], 'status' => $status, 'lines' => $lines, 'currency' => (string) ($o['transactions'][0]['price']['currency_code'] ?? $channel->setting('currency', 'USD')),
                    'ordered_at' => CarbonImmutable::createFromTimestampUTC((int) ($o['created_timestamp'] ?? $o['create_timestamp']))];
            }
        }
        $read = (int) $cursor + count($found);

        return [$orders, $found !== [] && $read < (int) $answer->json('count') ? (string) $read : null];
    }

    // -------------------------------------------------------------------------------------------

    /** @param callable(PendingRequest, string): Response $ask */
    private function call(Channel $channel, callable $ask): Response
    {
        $app = $this->app();

        return $this->withToken($channel, fn (string $token): Response => $ask($this->http()->withToken($token)->withHeaders(['x-api-key' => $app['client_id'].':'.$app['client_secret']]), config('inventory.etsy.api_url').'/application'));
    }
}

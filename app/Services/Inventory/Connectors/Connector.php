<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Listing;
use Carbon\CarbonImmutable;

/**
 * One marketplace API. Long lists come page by page, so a run can stop and go on later: a method gets the cursor
 * it returned last (null = from the start) and returns the next one (null = done).
 */
interface Connector
{
    /**
     * Tries the keys. Returns the account's name, an id that is the same whenever this account is connected, and
     * settings to keep.
     *
     * @return array{name: string, account: string, settings: array<string, mixed>}
     *
     * @throws ConnectorFailed
     */
    public function check(Channel $channel): array;

    /**
     * What is for sale there. quantity null = stock is not tracked there yet; left out = it comes in a later page.
     * price is what buyers pay, null when it shows none; left out = not read. meta may say: mrp and sale (prices there), and
     * several_prices when its variations cannot be told apart.
     * A row with "known" only adds to one that came before; alone it says nothing is for sale. What should be kept for
     * the whole account goes into $channel->settings and is saved with the page.
     *
     * @return array{0: list<array{external_id: string, sku?: string, title?: string, quantity?: ?int, price?: ?array{minor: int, currency: string}, fulfilled_by_channel?: bool, meta?: array<string, mixed>, known?: true}>, 1: ?string}
     *
     * @throws ConnectorFailed
     */
    public function listings(Channel $channel, ?string $cursor): array;

    /** How many listings send() takes at once. */
    public function batch(): int;

    /**
     * Sets stock.
     *
     * @param  list<array{0: Listing, 1: int}>  $updates
     * @return array<int, ?string> listing id => null when accepted, or why not
     *
     * @throws ConnectorFailed when nothing could be sent
     */
    public function send(Channel $channel, array $updates): array;

    /** How many listings sendPrices() takes at once. */
    public function priceBatch(): int;

    /**
     * Sets what buyers pay, and nothing else: sale prices, limits and prices for other groups of buyers stay.
     *
     * @param  list<array{0: Listing, 1: int, 2: string}>  $updates  listing, price, its currency
     * @return array<int, ?string> listing id => null when accepted, or why not. Some may be missing when it wants a break.
     *
     * @throws ConnectorFailed when nothing could be sent
     */
    public function sendPrices(Channel $channel, array $updates): array;

    /**
     * Orders placed or changed since a moment. Never asks for the buyer's name, address or phone number.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string} orders as OrderBook::record() takes them
     *
     * @throws ConnectorFailed
     */
    public function orders(Channel $channel, CarbonImmutable $since, ?string $cursor): array;
}

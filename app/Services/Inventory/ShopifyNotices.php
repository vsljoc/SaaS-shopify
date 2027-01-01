<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Jobs\HandleShopifyNotice;
use App\Mail\ShopifyDataRequestMail;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Models\Inventory\OrderLine;
use App\Models\Inventory\PriceChange;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\Shopify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * What Shopify tells every public app: a store removed the app, a store's data has to go (48 hours after that), a buyer
 * asks what is known about them, or a buyer's data has to go. We never read who a buyer is, so about buyers only their
 * orders matter here. Names and addresses inside a notice are neither kept nor logged.
 *
 * Only stores that came through our app are meant: keys a seller entered belong to an app of their own.
 */
final class ShopifyNotices
{
    public const REMOVED = 'app/uninstalled';

    public const ASKED = 'customers/data_request';

    public const FORGET_BUYER = 'customers/redact';

    public const FORGET_SHOP = 'shop/redact';

    /** The three Shopify calls "compliance topics". */
    public const PRIVACY = [self::ASKED, self::FORGET_BUYER, self::FORGET_SHOP];

    /** Stands where the number of an order was. */
    public const ERASED = 'Erased';

    public function __construct(private readonly Shopify $shopify, private readonly MarketplaceApps $apps, private readonly Channels $channels, private readonly LowStock $people) {}

    public function genuine(string $body, string $signature): bool
    {
        $secret = $this->apps->keys('shopify')['client_secret'] ?? '';

        return $secret !== '' && $signature !== '' && hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), $signature);
    }

    /**
     * Notes what has to be done. Shopify may send a notice more than once, with the same id.
     *
     * @param  array<string, mixed>  $notice
     */
    public function take(string $topic, array $notice, string $id): void
    {
        $shop = strtolower((string) ($notice['shop_domain'] ?? $notice['myshopify_domain'] ?? ''));
        $seen = 'shopify-notice.'.sha1($id);
        if (! in_array($topic, [self::REMOVED, ...self::PRIVACY], true) || ! Shopify::isShop($shop) || ($id !== '' && Cache::has($seen))) {
            return;
        }
        $orders = $notice['orders_requested'] ?? $notice['orders_to_redact'] ?? [];
        HandleShopifyNotice::dispatch($topic, $shop, array_values(array_filter(array_map('intval', is_array($orders) ? $orders : []))), (string) (int) ($notice['data_request']['id'] ?? 0));
        $id === '' ?: Cache::put($seen, true, now()->addDay());
    }

    /**
     * @param  list<int>  $orders  Shopify's numbers of the buyer's orders
     *
     * @throws ConnectorFailed when Shopify cannot be asked right now; the job comes back then
     */
    public function handle(string $topic, string $shop, array $orders, string $request): void
    {
        $channels = Channel::query()->where('kind', 'shopify')->where('settings->account', $shop)->where('settings->by_app', true)->get();
        match ($topic) {
            self::REMOVED => $channels->whereNull('removed_at')->reject(fn (Channel $c): bool => $this->letsUsIn($c))->each(fn (Channel $c) => $this->stop($c)),
            self::FORGET_SHOP => $channels->reject(fn (Channel $c): bool => $this->letsUsIn($c))->each(fn (Channel $c) => $this->erase($c)),
            self::FORGET_BUYER => $this->ordersOf($channels, $orders)->update(['number' => self::ERASED]),
            self::ASKED => $this->tell($channels, $shop, $orders, $request),
        };
    }

    /** Both notices may arrive after the app was installed again. Then the store lets us in, and nothing may be stopped or erased. */
    private function letsUsIn(Channel $channel): bool
    {
        if ($channel->removed_at !== null || $channel->credentials === null) {
            return false;
        }
        try {
            $this->shopify->check($channel);

            return true;
        } catch (ConnectorFailed $e) {
            return $e->why === ConnectorFailed::LATER ? throw $e : false;
        }
    }

    private function stop(Channel $channel): void
    {
        $channel->update(['status' => Channel::PROBLEM, 'credentials' => null, 'access_token' => null, 'token_expires_at' => null,
            'last_error' => 'The app was removed from this store in Shopify. Install it there again to go on, or disconnect the store here.']);
    }

    /**
     * Everything that came from the store goes: its listings, its orders, its name and address. The seller's own products
     * and their stock and prices stay, and so does every step of the stock, but without order and price: otherwise it would not add up.
     */
    private function erase(Channel $channel): void
    {
        $channel->removed_at === null ? $this->channels->disconnect($channel) : $channel->listings()->delete();
        Movement::query()->where('channel_id', $channel->id)->update(['order_id' => null, 'unit_price_minor' => null, 'note' => null]);
        // What was sent there and seen there. A price changed here is the seller's own.
        PriceChange::query()->where('channel_id', $channel->id)->whereIn('what', [PriceChange::SENT, PriceChange::THERE])->delete();
        do {
            $some = Order::query()->where('channel_id', $channel->id)->limit(500)->pluck('id');
            OrderLine::query()->whereIn('order_id', $some)->delete();
            Order::query()->whereKey($some->all())->delete();
        } while ($some->isNotEmpty());
        $channel->update(['name' => 'Shopify', 'settings' => null]); // Last: with the address a job that broke off finds it again.
    }

    /** Shopify names the store's owner as the one who answers the buyer, so they get what we have. @param list<int> $orders */
    private function tell(Collection $channels, string $shop, array $orders, string $request): void
    {
        foreach ($channels->groupBy('workspace_id') as $workspaceId => $mine) {
            $kept = $this->ordersOf($mine, $orders)->with('lines')->orderBy('ordered_at')->get()->map(static fn (Order $o): array => [
                'number' => $o->number, 'at' => $o->ordered_at->timezone('Asia/Kolkata')->format('j M Y, H:i'), 'lines' => $o->lines->map(static fn (OrderLine $l): string => $l->quantity.' × '.($l->title ?: $l->sku))->all(),
            ])->all();
            foreach ($this->people->people((string) $workspaceId) as $person) {
                Mail::to($person->email)->queue(new ShopifyDataRequestMail((string) $person->name, $shop, $request, $kept));
            }
        }
    }

    /** @param list<int> $orders */
    private function ordersOf(Collection $channels, array $orders): Builder
    {
        return Order::query()->whereIn('channel_id', $channels->pluck('id'))->whereIn('external_id', array_map(static fn (int $id): string => 'gid://shopify/Order/'.$id, $orders));
    }
}

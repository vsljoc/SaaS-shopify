<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\HandleShopifyNotice;
use App\Jobs\SyncInventoryChannel;
use App\Mail\ShopifyDataRequestMail;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Models\Inventory\OrderLine;
use App\Models\Inventory\PriceChange;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\Shopify;
use App\Services\Inventory\MarketplaceApps;
use App\Services\Inventory\OrderBook;
use App\Services\Inventory\ShopifyNotices;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;

/** Our own app at Shopify: installing it, access that renews itself, and Shopify's notices about privacy. */
final class ShopifyAppTest extends InventoryTestCase
{
    private const SHOP = 'asha.myshopify.com';

    private const SECRET = 'shopifyAppSecret';

    private const LISTING = 'https://apps.shopify.com/studio-stock';

    private const SCOPE = 'write_products,write_inventory,read_locations,read_orders';

    /** What Shopify answers to the next questions. */
    private string $scope = self::SCOPE;

    private int $given = 0;

    private bool $removed = false;

    private array $dead = [];

    private ?array $graph = null;

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(function (Request $r) {
            $shop = parse_url($r->url(), PHP_URL_HOST);
            if (str_ends_with($r->url(), '/admin/oauth/access_token')) {
                $this->assertSame(['shopify-app-id', self::SECRET], [$r['client_id'], $r['client_secret']]);
                if ($this->removed || in_array($r['refresh_token'] ?? null, $this->dead, true)) {
                    return Http::response(['error' => 'invalid_grant', 'error_description' => 'This request requires an active refresh_token'], 401);
                }
                $n = ++$this->given;

                return Http::response(['access_token' => 'shpat_'.$n, 'scope' => $this->scope, 'expires_in' => 3600, 'refresh_token' => 'shprt_'.$n, 'refresh_token_expires_in' => 7776000]);
            }
            $this->assertStringEndsWith('/admin/api/2026-10/graphql.json', $r->url());
            if ($this->status !== 200 || $this->removed) {
                return Http::response(['errors' => 'No'], $this->removed ? 401 : $this->status);
            }

            return Http::response($this->graph ?? ['data' => ['shop' => ['name' => 'Shop of '.strtok($shop, '.'), 'currencyCode' => 'INR'], 'locations' => ['nodes' => [['id' => 'gid://shopify/Location/1', 'name' => 'Pune', 'fulfillsOnlineOrders' => true]]]]]);
        });
    }

    private function app(bool $open = false, string $listing = ''): void
    {
        app(MarketplaceApps::class)->save('shopify', ['client_id' => 'shopify-app-id', 'client_secret' => self::SECRET, 'listing' => $listing], $open, $this->owner->id);
    }

    /** An address as Shopify writes it. */
    private function signed(string $path, array $query, string $secret = self::SECRET): string
    {
        $query += ['host' => 'YWRtaW4uc2hvcGlmeS5jb20vc3RvcmUvYXNoYQ==', 'timestamp' => (string) now()->getTimestamp()];
        ksort($query);

        return $path.'?'.http_build_query($query + ['hmac' => hash_hmac('sha256', http_build_query($query), $secret)]);
    }

    /** Opens the app in Shopify and gives the query Shopify's "Agree" page was called with. */
    private function agree(TestResponse $answer): array
    {
        $there = $answer->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://', $there);
        parse_str((string) parse_url($there, PHP_URL_QUERY), $asked);

        return ['to' => strtok($there, '?')] + $asked;
    }

    private function install(string $shop = self::SHOP): TestResponse
    {
        $asked = $this->agree($this->get($this->signed('/inventory/shopify', ['shop' => $shop])));

        return $this->get($this->signed('/inventory/shopify/back', ['shop' => $shop, 'code' => 'c0de', 'state' => $asked['state']]));
    }

    private function appChannel(array $over = []): Channel
    {
        return $this->channel('shopify', $over + ['name' => 'Asha on Shopify', 'credentials' => ['shop' => self::SHOP, 'refresh_token' => 'shprt_old'], 'access_token' => 'shpat_old', 'token_expires_at' => now()->addMinutes(30),
            'settings' => ['account' => self::SHOP, 'by_app' => true, 'location_id' => 'gid://shopify/Location/1', 'location_name' => 'Pune', 'currency' => 'INR']]);
    }

    // ---- Installing ---------------------------------------------------------------------------

    public function test_an_owner_who_is_signed_in_installs_the_app(): void
    {
        $this->app();
        $this->actingAs($this->owner);
        $asked = $this->agree($this->get($this->signed('/inventory/shopify', ['shop' => self::SHOP])));
        $this->assertSame(['https://asha.myshopify.com/admin/oauth/authorize', 'shopify-app-id', self::SCOPE, route('inventory.shopify.back'), 48],
            [$asked['to'], $asked['client_id'], $asked['scope'], $asked['redirect_uri'], strlen($asked['state'])]);
        $this->assertArrayNotHasKey('grant_options', $asked);
        Http::assertNothingSent();
        $back = $this->signed('/inventory/shopify/back', ['shop' => self::SHOP, 'code' => 'c0de', 'state' => $asked['state']]);
        $this->get($back)->assertSessionHasNoErrors()->assertRedirect(route('inventory.channels.show', Channel::query()->sole()->id));
        $channel = Channel::query()->sole();
        $this->assertSame(['Shop of asha', 'review', self::SHOP, 'shprt_1', 'shpat_1', $this->workspace->id, $this->owner->id, true, false],
            [$channel->name, $channel->status, $channel->setting('account'), $channel->credentials['refresh_token'], $channel->access_token, $channel->workspace_id, $channel->connected_by, $channel->isSignedIn(), $channel->isByFile()]);
        $this->assertSame(3600, (int) now()->diffInSeconds($channel->token_expires_at));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'access_token') && $r['code'] === 'c0de' && (string) $r['expiring'] === '1' && ! isset($r['grant_type']));
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        $row = DB::table('inv_channels')->first();
        $this->assertStringNotContainsString('shprt_1', $row->credentials.$row->settings.$row->access_token);
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Sign in at Shopify again')->assertDontSee('Change the keys');
        // The same answer a second time does nothing.
        $asks = count(Http::recorded());
        $this->get($back)->assertStatus(400)->assertSee('Open the app in Shopify again');
        $this->assertCount($asks, Http::recorded());

        // Opening the app in Shopify later leads to the store, with new access and no second connection.
        $this->install()->assertRedirect(route('inventory.channels.show', $channel->id))->assertSessionMissing('status');
        $this->assertSame([1, 'shprt_2', 'review'], [Channel::query()->count(), $channel->refresh()->credentials['refresh_token'], $channel->status]);
    }

    public function test_who_is_not_signed_in_agrees_at_shopify_first(): void
    {
        $this->app();
        $this->install()->assertRedirect(route('inventory.shopify.connect'));
        // No access is asked for before we know whose it is.
        Http::assertNothingSent();
        $this->assertSame(0, Channel::query()->count());
        $this->assertSame(['shop', 'until'], array_keys(session('shopify_waiting')));
        $this->get(route('inventory.shopify.connect'))->assertRedirect('/auth/login');
        $this->actingAs($this->owner);
        $asked = $this->agree($this->get(route('inventory.shopify.connect')));
        $this->assertSame('https://asha.myshopify.com/admin/oauth/authorize', $asked['to']);
        $this->get($this->signed('/inventory/shopify/back', ['shop' => self::SHOP, 'code' => 'c0de', 'state' => $asked['state']]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($this->workspace->id, Channel::query()->sole()->workspace_id);
        $this->assertNull(session('shopify_waiting'));
        // Without a store that waits there is nothing to connect.
        $this->get(route('inventory.shopify.connect'))->assertRedirect(route('inventory.channels.create', 'shopify'));
    }

    public function test_somebody_who_has_not_confirmed_their_email_confirms_it_first(): void
    {
        $this->app();
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->owner);
        $this->install()->assertRedirect(route('inventory.shopify.connect'));
        $this->get(route('inventory.shopify.connect'))->assertRedirect(route('verification.notice'));
        $this->assertSame(0, Channel::query()->count());
        // The link in the email leads on to the store.
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $this->owner->id, 'hash' => sha1($this->owner->email)]);
        $this->get($link)->assertRedirect(route('inventory.shopify.connect'));
    }

    public function test_who_also_helps_somebody_else_says_whose_stock_it_is(): void
    {
        $this->app();
        $friend = $this->user('Fay', 'fay@example.test');
        $second = $this->workspaceFor($friend, 'Second');
        $this->member($this->owner, $second->id, 'admin');
        foreach ([$this->workspace->id, $second->id] as $id) {
            $this->channel('amazon', ['workspace_id' => $id]);
        }
        $this->actingAs($this->owner);
        $this->install()->assertRedirect(route('inventory.shopify.connect'));
        $this->get(route('inventory.shopify.connect'))->assertOk()->assertSee('Where does asha.myshopify.com belong?')->assertSee('Fay')->assertSee('Yours')->assertDontSee('Second');
        $eve = $this->user('Eve', 'eve@example.test');
        $hers = $this->workspaceFor($eve, 'Eve');
        $this->get(route('inventory.shopify.connect', ['workspace' => $hers->id]))->assertNotFound();
        $asked = $this->agree($this->get(route('inventory.shopify.connect', ['workspace' => $second->id])));
        $this->get($this->signed('/inventory/shopify/back', ['shop' => self::SHOP, 'code' => 'c0de', 'state' => $asked['state']]))->assertSessionHasNoErrors();
        $this->assertSame($second->id, Channel::query()->where('kind', 'shopify')->sole()->workspace_id);

        // Who started on our page has chosen already.
        $this->app(true, self::LISTING);
        $this->get(route('inventory.shopify.store', ['workspace' => $this->workspace->id]))->assertRedirect(self::LISTING);
        $this->install('other.myshopify.com')->assertSessionHasNoErrors();
        $this->assertSame($this->workspace->id, Channel::query()->where('settings->account', 'other.myshopify.com')->sole()->workspace_id);
    }

    public function test_what_shopify_did_not_sign_is_refused(): void
    {
        $this->app();
        $this->actingAs($this->owner);
        $open = '/inventory/shopify';
        $this->get($open)->assertRedirect(route('inventory.channels.create', 'shopify'));
        $this->get($this->signed($open, ['shop' => self::SHOP], 'another secret'))->assertStatus(400)->assertSee('does not come from Shopify');
        $this->get(str_replace('asha', 'evil', $this->signed($open, ['shop' => self::SHOP])))->assertStatus(400);
        foreach (['evil.example.com', 'asha.myshopify.com.evil.example', "asha.myshopify.com\n", 'https://asha.myshopify.com'] as $shop) {
            $this->get($this->signed($open, ['shop' => $shop]))->assertStatus(400);
        }
        $this->get($open.'?shop='.self::SHOP.'&hmac[]=x')->assertStatus(400);
        $back = '/inventory/shopify/back';
        $start = fn (): string => $this->agree($this->get($this->signed($open, ['shop' => self::SHOP])))['state'];
        $this->get($this->signed($back, ['shop' => self::SHOP, 'code' => 'c', 'state' => 'not started']))->assertStatus(400);
        $start();
        $this->get($this->signed($back, ['shop' => self::SHOP, 'code' => 'c', 'state' => 'wrong']))->assertStatus(400);
        $state = $start();
        $this->get($this->signed($back, ['shop' => 'other.myshopify.com', 'code' => 'c', 'state' => $state]))->assertStatus(400);
        $state = $start();
        $this->get($this->signed($back, ['shop' => self::SHOP, 'code' => 'c', 'state' => $state], 'another secret'))->assertStatus(400);
        $state = $start();
        $this->get($this->signed($back, ['shop' => self::SHOP, 'state' => $state]))->assertStatus(400);
        $state = $start();
        $this->travel(21)->minutes();
        $this->get($this->signed($back, ['shop' => self::SHOP, 'code' => 'c', 'state' => $state]))->assertStatus(400);
        $this->assertSame(0, Channel::query()->count());
        Http::assertNothingSent();
    }

    public function test_every_right_has_to_be_given(): void
    {
        $this->app();
        $this->actingAs($this->owner);
        $this->scope = 'write_products,read_inventory,read_locations,read_orders';
        $this->install()->assertRedirect(route('inventory.channels.create', ['kind' => 'shopify', 'workspace' => $this->workspace->id]))->assertSessionHasErrors('sign_in');
        $this->assertStringContainsString('(write_inventory)', session('errors')->first('sign_in'));
        $this->assertSame(0, Channel::query()->count());
        // The right to write includes the right to read.
        $this->scope = 'write_products,write_inventory,read_locations,write_orders';
        $this->install()->assertSessionHasNoErrors();
        $this->assertSame(1, Channel::query()->count());
    }

    public function test_new_access_that_does_not_work_is_said_at_once(): void
    {
        $this->app();
        $this->actingAs($this->owner);
        $this->status = 401;
        $this->install()->assertRedirect(route('inventory.channels.create', ['kind' => 'shopify', 'workspace' => $this->workspace->id]))->assertSessionHasErrors('sign_in');
        $this->assertStringContainsString('does not let us in', session('errors')->first('sign_in'));
        $this->assertSame([0, 1], [Channel::query()->count(), $this->given]);
    }

    public function test_a_store_is_in_one_inventory_only(): void
    {
        $this->app();
        $eve = $this->user('Eve', 'eve@example.test');
        $hers = $this->workspaceFor($eve, 'Eve');
        $mine = $this->appChannel();
        $this->actingAs($eve);
        $this->install()->assertRedirect(route('inventory.channels.create', ['kind' => 'shopify', 'workspace' => $hers->id]))->assertSessionHasErrors(['sign_in' => 'This store is already connected to another inventory. Its owner can disconnect it there.']);
        $this->assertSame(['shprt_old', 1], [$mine->refresh()->credentials['refresh_token'], Channel::query()->count()]);
        // Fetching new access would end the access of the inventory it is in.
        Http::assertNothingSent();
        $this->get(route('inventory.shopify.again', $mine->id))->assertNotFound();
    }

    public function test_a_store_with_keys_changes_over_to_the_app(): void
    {
        $this->actingAs($this->owner);
        $keys = $this->channel('shopify');
        $listing = $this->listing($keys, 'MUG', $this->item('MUG', 5), 5);
        $this->get('/inventory/channels/'.$keys->id)->assertOk()->assertSee('Change the keys')->assertDontSee('has an app for this now');
        $this->assertFalse($keys->isSignedIn());
        $this->app(true, self::LISTING);
        $this->get('/inventory/channels/'.$keys->id)->assertOk()->assertSee('has an app for this now');
        $this->install()->assertSessionHasNoErrors()->assertRedirect(route('inventory.channels.show', $keys->id));
        $this->assertSame([['shop' => self::SHOP, 'refresh_token' => 'shprt_1'], 'active', true, 1], [$keys->refresh()->credentials, $keys->status, $keys->isSignedIn(), Channel::query()->count()]);
        $this->assertNotNull($listing->refresh()->item_id);
        $this->put('/inventory/channels/'.$keys->id.'/keys', $this->keys('shopify'))->assertNotFound();
    }

    public function test_it_is_not_there_while_it_is_not_set_up(): void
    {
        $this->actingAs($this->owner);
        $this->get($this->signed('/inventory/shopify', ['shop' => self::SHOP]))->assertNotFound();
        $this->get(route('inventory.shopify.back'))->assertNotFound();
        $this->get(route('inventory.shopify.connect'))->assertNotFound();
        $this->get(route('inventory.shopify.store'))->assertNotFound();
    }

    public function test_it_is_not_there_while_shopify_is_switched_off(): void
    {
        $this->app(true, self::LISTING);
        $this->actingAs($this->owner);
        // One request per address: inside a test Laravel keeps the controller of a route, and with it the switches.
        $this->switches(['inventory.shopify']);
        $open = $this->signed('/inventory/shopify', ['shop' => self::SHOP]);
        $this->get($open)->assertNotFound();
        $this->get(route('inventory.shopify.back'))->assertNotFound();
        $this->get(route('inventory.shopify.connect'))->assertNotFound();
        $this->get(route('inventory.shopify.store'))->assertNotFound();
        // With the whole inventory off its pages are stopped earlier, and notices about privacy are still taken.
        $this->switches(['inventory']);
        $this->get($open)->assertNotFound();
        $this->postNotice('shop/redact', ['shop_domain' => self::SHOP])->assertOk();
    }

    // ---- The pages ----------------------------------------------------------------------------

    public function test_customers_see_the_form_for_keys_until_the_app_is_open(): void
    {
        $boss = $this->user('Boss', 'boss@example.test', 'super_admin');
        $url = '/inventory/channels/connect/shopify';
        $this->app();
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Client secret')->assertDontSee('Shopify App Store');
        $this->get(route('inventory.shopify.store'))->assertNotFound();
        $this->actingAs($boss)->get($url)->assertOk()->assertSee('from the Dev Dashboard at Shopify')->assertSee('Only you see this page')->assertDontSee('Client secret');
        $this->get($url.'?by=keys')->assertOk()->assertSee('Client secret');
        $this->app(true, self::LISTING);
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Go to the Shopify App Store')->assertSee('target="_top"', false)->assertDontSee('Client secret')->assertDontSee('Only you see this page');
        $this->get($url.'?by=keys')->assertOk()->assertDontSee('Client secret');
        $this->post($url, $this->keys('shopify'))->assertSessionHasErrors('sign_in');
        $this->assertSame(0, Channel::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_platform_owner_sets_the_app_up(): void
    {
        $boss = $this->user('Boss', 'boss@example.test', 'super_admin');
        $this->actingAs($boss);
        $url = '/platform/marketplaces/shopify';
        $keys = ['client_id' => str_repeat('a1', 16), 'client_secret' => 'shpss_'.str_repeat('b2', 16)];
        $this->get('/platform/marketplaces')->assertOk()->assertSee('With their own keys until yours are here')->assertSee('compliance_topics')->assertSee(route('marketplaces.shopify.notices'))
            ->assertSee(route('inventory.shopify.open'))->assertSee(route('inventory.shopify.back'))->assertSee(self::SCOPE);
        $this->put($url, [])->assertSessionHasErrors(['client_id', 'client_secret']);
        $this->put($url, $keys + ['open' => '1'])->assertSessionHasErrors(['listing' => 'Enter the address of your app in the Shopify App Store. Your customers are sent there.']);
        $this->put($url, $keys + ['open' => '1', 'listing' => 'https://evil.example.com/app'])->assertSessionHasErrors('listing');
        $this->assertFalse(app(MarketplaceApps::class)->ready('shopify'));
        $this->put($url, $keys + ['open' => '0'])->assertSessionHasNoErrors();
        $this->assertSame([true, false, $keys + ['listing' => '']], [app(MarketplaceApps::class)->ready('shopify'), app(MarketplaceApps::class)->isOpen('shopify'), app(MarketplaceApps::class)->keys('shopify')]);
        $this->get('/platform/marketplaces')->assertOk()->assertSee('Only stores that install it')->assertSee('client_id = &quot;'.$keys['client_id'].'&quot;', false)->assertDontSee($keys['client_secret']);
        $this->put($url, ['client_id' => $keys['client_id'], 'client_secret' => '', 'open' => '1', 'listing' => self::LISTING])->assertSessionHasNoErrors();
        $this->assertSame([true, $keys + ['listing' => self::LISTING]], [app(MarketplaceApps::class)->isOpen('shopify'), app(MarketplaceApps::class)->keys('shopify')]);
        // Only stores that came through the app count as connected to it.
        $this->channel('shopify');
        $this->get('/platform/marketplaces')->assertOk()->assertDontSee('1 connected account');
        $this->appChannel();
        $this->get('/platform/marketplaces')->assertOk()->assertSee('1 connected account');
        $this->delete($url)->assertRedirect();
        $this->assertStringContainsString('with their own keys', session('status'));
    }

    // ---- Access that renews itself ------------------------------------------------------------

    public function test_access_is_renewed_before_it_ends_and_the_new_refresh_token_is_kept(): void
    {
        $this->app();
        $channel = $this->appChannel(['status' => Channel::REVIEW, 'listings_read_at' => null, 'token_expires_at' => now()->addSeconds(30)]);
        $this->graph = ['data' => ['productVariants' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]];
        $this->sync($channel);
        $this->assertSame(['shprt_1', 'shpat_1', null, self::SHOP], [$channel->credentials['refresh_token'], $channel->access_token, $channel->last_error, $channel->credentials['shop']]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'access_token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'shprt_old');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'graphql.json') && $r->header('X-Shopify-Access-Token') === ['shpat_1']);
        // Good for an hour: the next run asks for none.
        $channel->update(['listings_read_at' => null]);
        $this->sync($channel);
        $this->assertSame(1, $this->given);
        $this->travel(61)->minutes();
        $channel->update(['listings_read_at' => null]);
        $this->sync($channel);
        $this->assertSame(['shprt_2', 2], [$channel->credentials['refresh_token'], $this->given]);
    }

    public function test_a_run_uses_the_access_somebody_else_got_meanwhile(): void
    {
        $this->app();
        $channel = $this->appChannel(['token_expires_at' => now()->subMinute()]);
        $running = Channel::query()->find($channel->id);
        // The owner opened the app in Shopify, and that ended the refresh token this run still holds.
        $channel->update(['credentials' => ['shop' => self::SHOP, 'refresh_token' => 'shprt_new'], 'access_token' => 'shpat_new', 'token_expires_at' => now()->addHour()]);
        $this->dead = ['shprt_old'];
        app(Shopify::class)->check($running);
        $running->save();
        $this->assertSame([0, 'shprt_new', 'shpat_new'], [$this->given, $channel->refresh()->credentials['refresh_token'], $channel->access_token]);
    }

    public function test_only_one_at_a_time_gets_new_access(): void
    {
        $this->app();
        $channel = $this->appChannel(['token_expires_at' => now()->subMinute()]);
        // The clock stands still in these tests, so waiting has to move it.
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock('shopify-access.'.self::SHOP, 90);
        $this->assertTrue($lock->get());
        try {
            app(Shopify::class)->check($channel);
            $this->fail('It did not wait.');
        } catch (ConnectorFailed $e) {
            $this->assertSame(ConnectorFailed::LATER, $e->why);
        }
        Http::assertNothingSent();
        $lock->release();
        app(Shopify::class)->check($channel);
        $this->assertSame('shprt_1', $channel->refresh()->credentials['refresh_token']);
    }

    public function test_access_that_ended_asks_the_seller_and_trouble_of_our_app_does_not(): void
    {
        $this->app();
        $this->actingAs($this->owner);
        $channel = $this->appChannel();
        // A server that is not on the allowlist, or an app that may not read orders yet, is not the seller's to fix.
        $this->status = 403;
        $this->sync($channel);
        $this->assertSame(['active', true], [$channel->status, app(MarketplaceApps::class)->wasRefused('shopify')]);
        $this->assertStringContainsString('ours to fix', $channel->last_error);
        $this->status = 200;
        $this->graph = ['errors' => [['message' => 'This app is not approved to access the Order object.', 'extensions' => ['code' => 'ACCESS_DENIED']]]];
        $channel->update(['next_try_at' => null]);
        $this->sync($channel);
        $this->assertSame('active', $channel->status);
        $this->assertStringContainsString('ours to fix', $channel->last_error);

        $this->removed = true;
        $channel->update(['next_try_at' => null]);
        $this->sync($channel);
        $this->assertSame('problem', $channel->status);
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Sign in again');
        $this->get('/inventory/channels/'.$channel->id.'/sign-in')->assertRedirect(route('inventory.shopify.again', $channel->id));
        $asked = $this->agree($this->get(route('inventory.shopify.again', $channel->id)));
        $this->assertSame('https://asha.myshopify.com/admin/oauth/authorize', $asked['to']);
        $this->removed = false;
        $this->graph = null;
        $this->get($this->signed('/inventory/shopify/back', ['shop' => self::SHOP, 'code' => 'c0de', 'state' => $asked['state']]))->assertRedirect(route('inventory.channels.show', $channel->id))->assertSessionHas('status');
        $this->assertSame(['active', null], [$channel->refresh()->status, $channel->last_error]);
    }

    public function test_keys_of_the_sellers_own_app_work_as_before(): void
    {
        // Our app is not set up at all.
        $channel = $this->channel('shopify', ['status' => Channel::REVIEW, 'listings_read_at' => null]);
        Http::swap(new Factory);
        Http::fake(fn (Request $r) => str_ends_with($r->url(), 'access_token') ? Http::response($r['grant_type'] === 'client_credentials' && $r['client_id'] === 'sh-id' ? ['access_token' => 'own', 'expires_in' => 86399] : [], 200)
            : Http::response(['data' => ['productVariants' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]]]]));
        $this->sync($channel);
        $this->assertSame(['own', null, false], [$channel->access_token, $channel->last_error, $channel->isSignedIn()]);
    }

    // ---- Notices ------------------------------------------------------------------------------

    private function postNotice(string $topic, array $notice, string $id = '', ?string $signature = null): TestResponse
    {
        $body = json_encode($notice);

        return $this->call('POST', '/webhooks/shopify', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_TOPIC' => $topic, 'HTTP_X_SHOPIFY_WEBHOOK_ID' => $id,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $signature ?? base64_encode(hash_hmac('sha256', $body, self::SECRET, true))], $body);
    }

    private function handle(string $topic, array $orders = [], string $request = ''): void
    {
        (new HandleShopifyNotice($topic, self::SHOP, $orders, $request))->handle(app(ShopifyNotices::class));
    }

    /** A store with two counted orders. */
    private function sold(): Channel
    {
        $channel = $this->appChannel();
        $mug = $this->item('MUG', 10);
        $this->listing($channel, 'MUG', $mug, 10);
        foreach (['gid://shopify/Order/11' => 2, 'gid://shopify/Order/12' => 1] as $id => $pieces) {
            app(OrderBook::class)->record($channel, ['number' => '#'.substr($id, -2)] + $this->order($id, [['sku' => 'MUG', 'quantity' => $pieces]]));
        }
        $this->assertSame(7, $mug->refresh()->on_hand);

        return $channel;
    }

    public function test_only_shopify_can_send_a_notice_and_it_waits_for_nothing(): void
    {
        $notice = ['shop_id' => 1, 'shop_domain' => self::SHOP, 'customer' => ['id' => 5, 'email' => 'buyer@example.test', 'phone' => '555'], 'orders_to_redact' => [11, 12]];
        $this->postNotice('customers/redact', $notice)->assertStatus(503);
        $this->app();
        $this->postNotice('customers/redact', $notice, signature: 'wrong')->assertStatus(401);
        $this->postNotice('customers/redact', $notice, signature: '')->assertStatus(401);
        // Opened in a browser it is the normal page for an address that doesn't exist.
        $this->get('/webhooks/shopify')->assertNotFound();
        Queue::assertNothingPushed();
        $this->postNotice('customers/redact', $notice, 'id-1')->assertOk();
        Queue::assertPushed(HandleShopifyNotice::class, function (HandleShopifyNotice $job): bool {
            $this->assertSame(['customers/redact', self::SHOP, [11, 12]], [$job->topic, $job->shop, $job->orders]);
            $this->assertStringNotContainsString('buyer@example.test', serialize($job));

            return true;
        });
        // The same notice again, and one we did not ask for.
        $this->postNotice('customers/redact', $notice, 'id-1')->assertOk();
        $this->postNotice('orders/create', $notice, 'id-2')->assertOk();
        $this->postNotice('shop/redact', ['shop_domain' => 'evil.example.com'], 'id-3')->assertOk();
        Queue::assertPushed(HandleShopifyNotice::class, 1);
        $this->postNotice('app/uninstalled', ['id' => 1, 'myshopify_domain' => self::SHOP], 'id-4')->assertOk();
        Queue::assertPushed(HandleShopifyNotice::class, 2);
        Http::assertNothingSent();
    }

    public function test_a_store_that_removes_the_app_stops_and_can_come_back(): void
    {
        $this->app(true, self::LISTING);
        $this->actingAs($this->owner);
        $channel = $this->appChannel();
        $keys = $this->channel('shopify', ['settings' => ['account' => 'keys.myshopify.com']]);
        // The notice is late and the app is installed again already.
        $this->handle('app/uninstalled');
        $this->assertSame(['active', 'shprt_old'], [$channel->refresh()->status, $channel->credentials['refresh_token']]);
        // Shopify cannot be asked: the job comes back.
        $this->status = 503;
        try {
            $this->handle('app/uninstalled');
            $this->fail('It did not wait.');
        } catch (ConnectorFailed $e) {
            $this->assertSame(['later', 'active'], [$e->why, $channel->refresh()->status]);
        }
        $this->status = 200;
        $this->removed = true;
        $this->handle('app/uninstalled');
        $this->assertSame(['problem', null, null, 'active'], [$channel->refresh()->status, $channel->credentials, $channel->access_token, $keys->refresh()->status]);
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('The app was removed from this store')->assertSee('Install it again')->assertDontSee('Sign in at Shopify again');
        // An installation starts at Shopify.
        $this->get(route('inventory.shopify.again', $channel->id))->assertRedirect(self::LISTING);
        $this->app();
        $this->get(route('inventory.shopify.again', $channel->id))->assertRedirect(route('inventory.channels.show', $channel->id))->assertSessionHasErrors('sign_in');
        $this->removed = false;
        $this->install()->assertRedirect(route('inventory.channels.show', $channel->id));
        $this->assertSame(['active', null, 'shprt_1'], [$channel->refresh()->status, $channel->last_error, $channel->credentials['refresh_token']]);
    }

    public function test_a_stores_data_is_erased_and_the_stock_still_adds_up(): void
    {
        $this->app();
        $channel = $this->sold();
        $other = $this->channel('amazon');
        app(OrderBook::class)->record($other, $this->order('A-1', [['sku' => 'X', 'quantity' => 1]]));
        foreach ([[$channel->id, 'sent'], [$channel->id, 'there'], [$channel->id, 'here'], [$other->id, 'sent']] as [$id, $what]) {
            PriceChange::query()->create(['workspace_id' => $this->workspace->id, 'item_id' => Item::query()->firstOrFail()->id, 'channel_id' => $id, 'what' => $what, 'new_minor' => 500, 'currency' => 'INR', 'happened_at' => now()]);
        }
        // Installed again within the 48 hours.
        $this->handle('shop/redact');
        $this->assertSame(3, Order::query()->count());
        $this->removed = true;
        $this->handle('shop/redact');
        $row = DB::table('inv_channels')->where('id', $channel->id)->first();
        $this->assertSame(['Shopify', null, null, null], [$row->name, $row->settings, $row->credentials, $row->access_token]);
        $this->assertNotNull($row->removed_at);
        $this->assertSame([0, 1, 1], [Listing::query()->where('channel_id', $channel->id)->count(), Order::query()->count(), OrderLine::query()->count()]);
        $this->assertSame(0, Movement::query()->where('channel_id', $channel->id)->where(fn ($q) => $q->whereNotNull('order_id')->orWhereNotNull('unit_price_minor')->orWhereNotNull('note'))->count());
        $this->assertSame([[$channel->id, 'here'], [$other->id, 'sent']], PriceChange::query()->orderBy('id')->get()->map(fn (PriceChange $c): array => [$c->channel_id, $c->what])->all());
        $this->assertHistoryAddsUp();
        $this->handle('shop/redact'); // A second time there is nothing left.
    }

    public function test_a_store_that_was_disconnected_here_is_erased_too(): void
    {
        $this->app();
        $channel = $this->sold();
        $this->actingAs($this->owner)->delete('/inventory/channels/'.$channel->id)->assertRedirect();
        $this->assertSame([2, self::SHOP, null], [Order::query()->count(), $channel->refresh()->setting('account'), $channel->credentials]);
        $this->handle('shop/redact');
        $this->assertSame([0, null, 'Shopify'], [Order::query()->count(), $channel->refresh()->settings, $channel->name]);
        $this->assertHistoryAddsUp();
    }

    public function test_a_buyers_orders_lose_their_number_and_are_not_counted_twice(): void
    {
        $this->app();
        $channel = $this->sold();
        $this->handle('customers/redact', [11, 99]);
        $this->assertSame(['Erased', '#12'], Order::query()->orderBy('external_id')->pluck('number')->all());
        // Shopify shows the order again because it changed.
        app(OrderBook::class)->record($channel, ['number' => '#11'] + $this->order('gid://shopify/Order/11', [['sku' => 'MUG', 'quantity' => 2]]));
        $this->assertSame(['Erased', '#12'], Order::query()->orderBy('external_id')->pluck('number')->all());
        $this->assertSame(7, Item::query()->sole()->on_hand);
    }

    public function test_the_store_owner_gets_what_is_kept_about_a_buyer(): void
    {
        Mail::fake();
        $this->app();
        $this->sold();
        $this->member($this->user('Ravi', 'ravi@example.test'), $this->workspace->id, 'member');
        $this->handle('customers/data_request', [12], '9999');
        Mail::assertQueued(ShopifyDataRequestMail::class, 1);
        Mail::assertQueued(ShopifyDataRequestMail::class, function (ShopifyDataRequestMail $mail): bool {
            $this->assertTrue($mail->hasTo('asha@example.test'));
            $mail->assertSeeInHtml('#12')->assertSeeInHtml('1 × MUG')->assertSeeInHtml('request 9999')->assertDontSeeInHtml('#11');

            return true;
        });
        $this->handle('customers/data_request', [77], '10000');
        Mail::assertQueued(ShopifyDataRequestMail::class, fn (ShopifyDataRequestMail $mail): bool => $mail->orders === []);
    }
}

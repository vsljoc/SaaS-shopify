<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\SyncInventoryChannel;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Order;
use App\Models\User;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\EbayNotices;
use App\Services\Inventory\MarketplaceApps;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** Our own apps at eBay, Etsy and Walmart: their keys, how sellers sign in, and eBay's notices about closed accounts. */
final class MarketplaceAppsTest extends InventoryTestCase
{
    private const EBAY = ['client_id' => 'Studio-Stock-PRD-1234567', 'client_secret' => 'PRD-98765abcdef', 'ru_name' => 'Studio-Studio-Stock-abcde'];

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boss = $this->user('Boss', 'boss@example.test', 'super_admin');
        $this->assertTrue($this->boss->isSuperAdmin());
    }

    private function saved(): string
    {
        return (string) DB::table('platform_settings')->where('key', MarketplaceApps::SETTING)->value('value');
    }

    // ---- The owner's page ---------------------------------------------------------------------

    public function test_only_the_platform_owner_sees_and_changes_the_apps(): void
    {
        $this->get('/platform/marketplaces')->assertRedirect('/auth/login');
        $this->put('/platform/marketplaces', ['shown' => ['inventory.ebay'], 'on' => []])->assertRedirect('/auth/login');
        $this->actingAs($this->owner);
        $this->get('/platform/marketplaces')->assertForbidden();
        $this->put('/platform/marketplaces', ['shown' => ['inventory.ebay'], 'on' => []])->assertForbidden();
        $this->assertTrue(app(ChannelSync::class)->allowed('ebay'));
        $this->put('/platform/marketplaces/ebay', self::EBAY)->assertForbidden();
        $this->delete('/platform/marketplaces/ebay')->assertForbidden();
        $this->actingAs($this->boss);
        $page = $this->get('/platform/marketplaces')->assertOk();
        foreach (['ebay', 'etsy', 'walmart'] as $kind) {
            $page->assertSee('value="'.route('inventory.channels.sign-in.back', $kind).'"', false);
        }
        $page->assertSee('value="'.route('marketplaces.ebay.deletion').'"', false)->assertSee(app(EbayNotices::class)->token())->assertSee('By file until the keys are here')->assertSee('take only https');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32,80}$/', app(EbayNotices::class)->token());
        $this->put('/platform/marketplaces/amazon', self::EBAY)->assertNotFound();
        $this->delete('/platform/marketplaces/ebay')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_app_keys_are_checked_tried_and_never_shown(): void
    {
        $this->actingAs($this->boss);
        $url = '/platform/marketplaces/ebay';
        $known = false;
        Http::fake(['https://api.ebay.com/identity/v1/oauth2/token' => function () use (&$known) {
            return $known ? Http::response(['access_token' => 'app', 'expires_in' => 7200]) : Http::response(['error' => 'invalid_client'], 401);
        }]);
        $this->put($url, [])->assertSessionHasErrors(['client_id', 'client_secret', 'ru_name']);
        $this->put($url, ['client_id' => 'Studio-Stock-SBX-1234567'] + self::EBAY)->assertSessionHasErrors('client_id');
        $this->put($url, ['client_secret' => 'SBX-98765abcdef'] + self::EBAY)->assertSessionHasErrors('client_secret');
        $this->put($url, ['ru_name' => 'https://example.test/back'] + self::EBAY)->assertSessionHasErrors('ru_name');
        Http::assertNothingSent();
        $this->put($url, self::EBAY + ['kind' => 'ebay'])->assertSessionHasErrors(['client_id' => 'eBay does not know this App ID and Cert ID together. Copy both from the Production column.']);
        $this->assertSame('', $this->saved());
        $this->assertNull(session()->getOldInput('client_secret'));
        $this->get('/platform/marketplaces')->assertOk()->assertSee('data-job-open', false)->assertSee(self::EBAY['client_id'])->assertDontSee(self::EBAY['client_secret']);

        $known = true;
        $this->put($url, self::EBAY + ['kind' => 'ebay', 'open' => '0'])->assertSessionHasNoErrors()->assertRedirect(route('platform.marketplaces'));
        $this->assertStringNotContainsString(self::EBAY['client_secret'], $this->saved());
        $this->assertSame(self::EBAY, app(MarketplaceApps::class)->keys('ebay'));
        $this->get('/platform/marketplaces')->assertOk()->assertSee('Only you can connect it')->assertSee('Saved. Leave it empty to keep it.')->assertDontSee(self::EBAY['client_secret']);
        // Opening it to everybody needs no secret again; another app does.
        $asked = count(Http::recorded());
        $this->put($url, ['client_secret' => '', 'open' => '1'] + self::EBAY)->assertSessionHasNoErrors();
        $this->assertCount($asked, Http::recorded());
        $this->assertSame([true, self::EBAY], [app(MarketplaceApps::class)->isOpen('ebay'), app(MarketplaceApps::class)->keys('ebay')]);
        $this->put($url, ['client_secret' => '', 'client_id' => 'Other-Stock-PRD-1234567'] + self::EBAY)->assertSessionHasErrors('client_secret');
        // A wrong new secret never replaces the one that works, and raises no alarm about it.
        $known = false;
        $this->put($url, ['client_secret' => 'PRD-wrong-wrong'] + self::EBAY)->assertSessionHasErrors('client_id');
        $this->assertSame([self::EBAY, false], [app(MarketplaceApps::class)->keys('ebay'), app(MarketplaceApps::class)->wasRefused('ebay')]);

        $this->channel('ebay');
        $this->get('/platform/marketplaces')->assertOk()->assertSee('1 connected account');
        $this->delete($url)->assertRedirect(route('platform.marketplaces'));
        $this->assertFalse(app(MarketplaceApps::class)->ready('ebay'));
        $this->assertSame(1, Channel::query()->connected()->count());
        // It waits an hour between its tries by now. With the right keys it goes on at once; opening it to everybody changes no waiting time.
        $known = true;
        Channel::query()->update(['next_try_at' => now()->addHour()]);
        $this->put($url, self::EBAY)->assertSessionHasNoErrors();
        $this->assertNull(Channel::query()->sole()->next_try_at);
        Channel::query()->update(['next_try_at' => now()->addHour()]);
        $this->put($url, ['client_secret' => '', 'open' => '1'] + self::EBAY)->assertSessionHasNoErrors();
        $this->assertNotNull(Channel::query()->sole()->next_try_at);
    }

    public function test_etsy_keys_are_tried_and_walmart_keys_cannot_be(): void
    {
        $this->actingAs($this->boss);
        $this->marketplaceApp('etsy');
        Http::fake(['https://api.etsy.com/v3/application/openapi-ping' => fn (Request $r) => $r->header('x-api-key') === ['goodkeystring123:goodsecret'] ? Http::response(['application_id' => 5]) : Http::response(['error' => 'Shared secret is invalid for this API key.'], 403)]);
        $this->put('/platform/marketplaces/etsy', ['client_id' => 'goodkeystring123', 'client_secret' => 'badsecret'])->assertSessionHasErrors(['client_id' => 'Etsy does not know this keystring and shared secret together, or the app is not approved yet.']);
        $this->assertFalse(app(MarketplaceApps::class)->wasRefused('etsy'));
        $this->put('/platform/marketplaces/etsy', ['client_id' => 'goodkeystring123', 'client_secret' => 'goodsecret'])->assertSessionHasNoErrors();
        $this->put('/platform/marketplaces/walmart', ['client_id' => '7b2c8e1a-1111', 'client_secret' => 'AbC_123-xyz=='])->assertSessionHasNoErrors();
        $this->assertSame([true, true, false], [app(MarketplaceApps::class)->ready('etsy'), app(MarketplaceApps::class)->ready('walmart'), app(MarketplaceApps::class)->isOpen('walmart')]);
        $this->assertStringNotContainsString('goodsecret', $this->saved());
    }

    // ---- What customers can connect -----------------------------------------------------------

    public function test_the_owner_chooses_what_customers_can_connect(): void
    {
        $url = '/platform/marketplaces';
        // As it is in the beginning: what needs an approval first is off, the rest waits for the tool.
        DB::table('platform_settings')->where('key', 'tools')->delete();
        app()->forgetScopedInstances();
        $this->channel('woocommerce');
        $page = preg_replace('/\s+/', ' ', (string) $this->actingAs($this->boss)->get($url)->assertOk()->assertSee('The Inventory tool is off')->assertSee('Only after approval')->assertSee('1 account is connected.')->getContent());
        foreach (['amazon' => false, 'flipkart' => false, 'shopify' => true, 'ebay' => true, 'woocommerce' => true, 'meesho' => true, 'other' => true] as $kind => $on) {
            $this->assertSame($on, str_contains($page, 'value="inventory.'.$kind.'" checked'), $kind);
            $this->assertStringContainsString('name="shown[]" value="inventory.'.$kind.'"', $page);
        }
        $this->put($url, ['shown' => ['inventory.amazon', 'inventory.meesho', 'inventory.etsy'], 'on' => ['inventory.amazon', 'inventory.etsy']])->assertRedirect(route('platform.marketplaces'))
            ->assertSessionHas('status', 'Saved. On for your customers: Amazon. Off for your customers: Meesho.');
        // Only marketplaces can be switched here, and nothing else changed.
        $this->put($url, ['shown' => ['inventory'], 'on' => ['inventory']])->assertSessionHasErrors('shown.0');
        $this->put($url, ['shown' => ['inventory.amazon'], 'on' => ['calendar']])->assertSessionHasErrors('on.0');
        $this->put($url, [])->assertSessionHasErrors('shown');
        $saved = json_decode((string) DB::table('platform_settings')->where('key', 'tools')->value('value'), true);
        $this->assertSame([['inventory.meesho'], ['inventory.amazon']], [$saved['off'], $saved['on']]);
    }

    public function test_the_owner_tries_what_is_off_for_customers(): void
    {
        $mine = $this->workspaceFor($this->boss, 'Boss');
        $this->switches(['inventory.amazon', 'inventory.meesho', 'inventory.walmart']);
        $this->actingAs($this->owner)->get('/inventory/channels')->assertOk()->assertSee('Connect<span class="sr-only"> eBay', false)->assertDontSee('Connect<span class="sr-only"> Amazon', false)->assertDontSee('it is off for your customers');
        $this->get('/inventory/channels/connect/amazon')->assertNotFound();
        $this->post('/inventory/channels/connect/meesho')->assertNotFound();

        $this->actingAs($this->boss);
        app()->forgetScopedInstances();
        $this->get('/inventory/channels/connect/amazon?workspace='.$mine->id)->assertOk()->assertSee('Amazon is off for your customers.')->assertSee('Refresh token');
        $this->get('/inventory/channels/connect/ebay?workspace='.$mine->id)->assertOk()->assertDontSee('is off for your customers.');
        $this->post('/inventory/channels/connect/meesho?workspace='.$mine->id)->assertSessionHasNoErrors();
        $channel = Channel::query()->sole();
        $this->assertSame([$mine->id, 'meesho', $this->boss->id], [$channel->workspace_id, $channel->kind, (int) $channel->connected_by]);
        $this->get('/inventory/channels?workspace='.$mine->id)->assertOk()->assertSee('/inventory/channels/'.$channel->id)->assertSee('Only you see it: it is off for your customers.')->assertDontSee('Not available right now');
        $this->get('/inventory/channels/'.$channel->id)->assertOk();
        // Opening an app to everybody does not open the marketplace.
        $this->put('/platform/marketplaces/walmart', ['client_id' => '7b2c8e1a-1111', 'client_secret' => 'AbC_123-xyz==', 'open' => '1'])->assertSessionHas('status', 'Walmart is saved. It is still off for your customers: switch it on at the top of this page.');
    }

    public function test_only_the_owners_accounts_run_while_a_marketplace_is_off(): void
    {
        $theirs = $this->channel('amazon', ['connected_by' => $this->owner->id]);
        $mine = $this->channel('amazon', ['connected_by' => $this->boss->id, 'workspace_id' => $this->workspaceFor($this->boss, 'Boss')->id]);
        $this->switches(['inventory.amazon']);
        $sync = app(ChannelSync::class);
        $this->assertSame([false, true], [$sync->runs($theirs), $sync->runs($mine)]);
        $this->assertSame([false, false, true], [$sync->allowed('amazon'), $sync->allowed('amazon', $this->owner), $sync->allowed('amazon', $this->boss)]);
        $this->assertSame(1, $sync->queueDue());
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        Queue::assertPushed(SyncInventoryChannel::class, fn ($job) => $job->channelId === $mine->id);
        $this->sync($theirs);
        Http::assertNothingSent();
        // The customer's account is shown, and says so. Helping them, the owner sees the same.
        $this->actingAs($this->owner)->get('/inventory/channels')->assertOk()->assertSee('Not available right now')->assertDontSee('/inventory/channels/'.$theirs->id.'"', false);
        $this->switches(['inventory']);
        $this->assertSame([false, false], [app(ChannelSync::class)->runs($mine), app(ChannelSync::class)->allowed('amazon', $this->boss)]);
    }

    public function test_a_marketplace_in_use_stays_on_at_the_update(): void
    {
        $update = fn () => (require database_path('migrations/2027_01_15_000001_keep_used_marketplaces_on.php'))->up();
        $tools = fn (): array => json_decode((string) DB::table('platform_settings')->where('key', 'tools')->value('value'), true);
        $save = fn (array $value) => DB::table('platform_settings')->updateOrInsert(['key' => 'tools'], ['value' => json_encode($value)]);
        $save(['off' => ['wallet'], 'on' => ['inventory']]);
        $this->channel('flipkart', ['removed_at' => now()]);
        $this->channel('shopify');
        $update();
        $this->assertSame(['off' => ['wallet'], 'on' => ['inventory']], $tools());
        $this->channel('amazon');
        $update();
        $update();
        $this->assertSame(['off' => ['wallet'], 'on' => ['inventory', 'inventory.amazon']], $tools());
        // The owner had switched it off: that stays.
        $save(['off' => ['inventory.amazon'], 'on' => ['inventory']]);
        $update();
        $this->assertSame(['off' => ['inventory.amazon'], 'on' => ['inventory']], $tools());
        DB::table('platform_settings')->where('key', 'tools')->delete();
        $update();
        $this->assertSame(['off' => [], 'on' => ['inventory.amazon']], $tools());
    }

    public function test_the_keys_form_is_checked_before_saving_without_saving(): void
    {
        $this->actingAs($this->boss);
        $ask = fn (array $keys) => $this->putJson('/platform/marketplaces/ebay', $keys, ['Precognition' => 'true', 'Precognition-Validate-Only' => 'client_id']);
        $ask(['client_id' => 'Studio-SBX-1234567'])->assertUnprocessable()->assertJsonValidationErrorFor('client_id');
        $ask(self::EBAY)->assertNoContent();
        $this->assertSame('', $this->saved());
        Http::assertNothingSent();
    }

    // ---- From files to a direct connection ----------------------------------------------------

    public function test_it_works_by_file_until_the_app_is_open(): void
    {
        $this->actingAs($this->owner);
        $this->get('/inventory/channels/connect/ebay')->assertOk()->assertSee('Download the stock sheet from eBay')->assertDontSee('and sign in')->assertDontSee('connected directly');
        $this->get('/inventory/channels/sign-in/ebay/start')->assertNotFound();
        $this->marketplaceApp('ebay', false);
        $this->get('/inventory/channels/connect/ebay')->assertOk()->assertDontSee('and sign in');
        $this->get('/inventory/channels/sign-in/ebay/start')->assertNotFound();
        // The platform owner can try it first.
        $this->actingAs($this->boss)->get('/inventory/channels/connect/ebay')->assertOk()->assertSee('Go to eBay and sign in');
        $this->actingAs($this->owner);
        $this->marketplaceApp('ebay');
        $this->marketplaceApp('etsy');
        $this->get('/inventory/channels')->assertOk()->assertSeeInOrder(['Connected directly', 'eBay', 'Etsy', 'By file', 'Walmart']);
        $this->get('/inventory/channels/connect/ebay')->assertOk()->assertSee('Go to eBay and sign in')->assertSee('target="_top"', false)
            // A side job hides the buttons of a page; this one has no form, so its button has to stay.
            ->assertSee('class="form-actions" data-job-keep', false)->assertDontSee('trademark of Etsy');
        $this->get('/inventory/channels/connect/etsy')->assertOk()->assertSee('is a trademark of Etsy, Inc.')->assertSee('not endorsed or certified by Etsy, Inc.');
        // Files stay possible.
        $this->get('/inventory/channels/connect/ebay?by=file')->assertOk()->assertSee('Download the stock sheet from eBay')->assertSee('connected directly');
        $this->post('/inventory/channels/connect/ebay?workspace='.$this->workspace->id, ['name' => 'Old eBay'])->assertRedirect();
        $file = Channel::query()->sole();
        $this->assertSame([true, 'active', 'Old eBay'], [$file->isByFile(), $file->status, $file->name]);
        $this->get('/inventory/channels/'.$file->id)->assertOk()->assertSee('can be connected directly now')->assertSee('Their stock sheet');
        $this->get('/inventory/channels/'.$file->id.'/sign-in')->assertNotFound();
        $this->get('/inventory/channels/connect/ebay')->assertOk()->assertSee('You already keep Old eBay by file');
    }

    public function test_orders_that_came_in_directly_are_not_counted_again_from_a_file(): void
    {
        $this->actingAs($this->owner);
        $mug = $this->item('MUG', 10);
        $file = $this->channel('ebay', ['settings' => null, 'credentials' => null, 'name' => 'Old eBay']);
        $direct = $this->channel('ebay', ['name' => 'asha-shop']);
        $book = app(\App\Services\Inventory\OrderBook::class);
        $this->listing($direct, 'MUG', $mug, 10);
        $book->record($direct, $this->order('11-1', [['sku' => 'MUG', 'quantity' => 2]]));
        // From before the direct connection started: known there, but not taken off.
        $book->record($direct, $this->order('11-2', [['sku' => 'MUG', 'quantity' => 1]], 'open', '2027-01-03 05:00:00'));
        $this->assertSame(8, $mug->refresh()->on_hand);
        $file->update(['counting_from' => now()->subDays(5)]);
        $this->get('/inventory/channels/'.$file->id)->assertOk()->assertSee('asha-shop is connected directly now');
        $csv = "Order number,Sale date,Custom label,Item title,Quantity,Sold for\n11-1,Jan-04-27,MUG,Mug,2,£10.00\n11-2,Jan-03-27,MUG,Mug,1,£10.00\n11-3,Jan-04-27,MUG,Mug,1,$10.00\n";
        $this->post('/inventory/channels/'.$file->id.'/order-file', ['file' => UploadedFile::fake()->createWithContent('orders.csv', $csv)])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('2 new orders, 1 already known.', session('status'));
        $this->assertSame(6, $mug->refresh()->on_hand);
        $this->assertSame(['11-2', '11-3'], Order::query()->where('channel_id', $file->id)->orderBy('number')->pluck('number')->all());
        $this->assertSame(['GBP', 'USD'], Order::query()->where('channel_id', $file->id)->orderBy('number')->pluck('currency')->all());
        // While the direct one waits to be started it says what to do first.
        $direct->update(['status' => Channel::REVIEW]);
        $this->get('/inventory/channels/'.$direct->id)->assertOk()->assertSee('You also keep Old eBay by file.');
    }

    // ---- Signing in ---------------------------------------------------------------------------

    /** Starts a sign-in and gives the query eBay was called with. */
    private function leave(string $url): array
    {
        $there = $this->get($url)->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($there, PHP_URL_QUERY), $asked);

        return ['to' => strtok($there, '?')] + $asked;
    }

    public function test_a_seller_signs_in_at_ebay(): void
    {
        $this->actingAs($this->owner);
        $this->marketplaceApp('ebay');
        $user = ['userId' => 'U-1', 'username' => 'asha-shop', 'registrationMarketplaceId' => 'EBAY_GB'];
        Http::fake(function (Request $r) use (&$user) {
            return str_contains($r->url(), 'oauth2/token') ? Http::response(['access_token' => 'user-token', 'expires_in' => 7200, 'refresh_token' => 'user-refresh', 'refresh_token_expires_in' => 47304000])
                : ($r->url() === 'https://apiz.ebay.com/commerce/identity/v1/user/' ? Http::response($user) : $this->fail($r->url()));
        });
        $asked = $this->leave('/inventory/channels/sign-in/ebay/start?workspace='.$this->workspace->id);
        $this->assertSame(['https://auth.ebay.com/oauth2/authorize', 'ebay-app-id', 'Studio-Studio-run', 'code', 'login'], [$asked['to'], $asked['client_id'], $asked['redirect_uri'], $asked['response_type'], $asked['prompt']]);
        $this->assertContains('https://api.ebay.com/oauth/api_scope/sell.listing', explode(' ', $asked['scope']));
        $this->assertSame(48, strlen($asked['state']));
        $back = '/inventory/channels/sign-in/ebay?code=v%5E1.1%23i&expires_in=299&state=';
        $this->get($back.$asked['state'])->assertSessionHasNoErrors()->assertRedirect();
        $channel = Channel::query()->sole();
        $this->assertSame(['asha-shop', 'review', 'U-1', 'GBP', 'user-refresh', 'user-token', $this->owner->id, $this->workspace->id],
            [$channel->name, $channel->status, $channel->setting('account'), $channel->setting('currency'), $channel->credentials['refresh_token'], $channel->access_token, $channel->connected_by, $channel->workspace_id]);
        $this->assertTrue($channel->isSignedIn());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2/token') && $r['code'] === 'v^1.1#i' && $r['redirect_uri'] === 'Studio-Studio-run' && $r->header('Authorization') === ['Basic '.base64_encode('ebay-app-id:ebayAppSecret')]);
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        $row = DB::table('inv_channels')->first();
        $this->assertStringNotContainsString('user-refresh', $row->credentials.$row->settings);

        // The same answer a second time does nothing.
        $asks = count(Http::recorded());
        $this->get($back.$asked['state'])->assertRedirect(route('inventory.channels.index'))->assertSessionHasErrors('sign_in');
        $this->assertCount($asks, Http::recorded());
        // The same account again is refused, also from another workspace.
        $asked = $this->leave('/inventory/channels/sign-in/ebay/start');
        $this->get($back.$asked['state'])->assertSessionHasErrors(['sign_in' => 'This account is already connected to an inventory.']);
        $this->assertSame(1, Channel::query()->count());

        // Renewing: the other account is refused, the right one goes on where it stopped.
        $channel->update(['status' => Channel::PROBLEM, 'last_error' => 'Sign in again.', 'counting_from' => now()->subDay()]);
        $user['userId'] = 'U-2';
        $asked = $this->leave('/inventory/channels/'.$channel->id.'/sign-in');
        $this->get($back.$asked['state'])->assertRedirect('/inventory/channels/'.$channel->id)->assertSessionHasErrors('sign_in');
        $this->assertStringContainsString('another eBay account', session('errors')->first('sign_in'));
        $this->assertSame('problem', $channel->refresh()->status);
        $user['userId'] = 'U-1';
        $asked = $this->leave('/inventory/channels/'.$channel->id.'/sign-in');
        $this->get($back.$asked['state'])->assertSessionHasNoErrors()->assertRedirect('/inventory/channels/'.$channel->id);
        $this->assertSame(['active', null, 'U-1'], [$channel->refresh()->status, $channel->last_error, $channel->setting('account')]);
        $this->put('/inventory/channels/'.$channel->id.'/keys', ['client_id' => 'x'])->assertNotFound();
    }

    public function test_an_answer_that_was_not_asked_for_is_refused(): void
    {
        $this->actingAs($this->owner);
        $this->marketplaceApp('ebay');
        $this->marketplaceApp('etsy');
        $index = route('inventory.channels.index');
        $this->get('/inventory/channels/sign-in/ebay?code=x&state=y')->assertRedirect($index)->assertSessionHasErrors('sign_in');
        $this->get($index)->assertOk()->assertSee('took too long or was not started here');
        $start = '/inventory/channels/sign-in/ebay/start';
        $this->leave($start);
        $this->get('/inventory/channels/sign-in/ebay?code=x&state=wrong')->assertRedirect($index)->assertSessionHasErrors('sign_in');
        $state = $this->leave($start)['state'];
        $this->get('/inventory/channels/sign-in/etsy?code=x&state='.$state)->assertRedirect($index)->assertSessionHasErrors('sign_in');
        $state = $this->leave($start)['state'];
        $this->get('/inventory/channels/sign-in/ebay?code[]=x&state[]='.$state)->assertSessionHasErrors('sign_in');
        $state = $this->leave($start)['state'];
        $this->travel(21)->minutes();
        $this->get('/inventory/channels/sign-in/ebay?code=x&state='.$state)->assertRedirect($index)->assertSessionHasErrors('sign_in');
        // Who says no comes back to where they started, at eBay without the state.
        $this->leave($start.'?workspace='.$this->workspace->id);
        $this->get('/inventory/channels/sign-in/ebay')->assertRedirect(route('inventory.channels.create', ['kind' => 'ebay', 'workspace' => $this->workspace->id]))->assertSessionHasErrors('sign_in');
        $this->assertStringContainsString('gave us no access', session('errors')->first('sign_in'));
        $this->get('/inventory/channels/sign-in/amazon?code=x')->assertRedirect($index);
        $this->get('/inventory/channels/sign-in/nowhere?code=x')->assertNotFound();
        $this->assertSame(0, Channel::query()->count());
        Http::assertNothingSent();
        // Other people's connections cannot be signed in to.
        $other = $this->user('Eve', 'eve@example.test');
        $this->workspaceFor($other, 'Eve');
        $mine = $this->channel('ebay');
        $this->actingAs($other)->get('/inventory/channels/'.$mine->id.'/sign-in')->assertNotFound();
    }

    public function test_a_marketplace_that_is_switched_off_cannot_be_signed_in_to(): void
    {
        $this->switches(['inventory.ebay']);
        $this->marketplaceApp('ebay');
        $mine = $this->channel('ebay');
        $this->actingAs($this->owner);
        foreach (['/inventory/channels/sign-in/ebay/start', '/inventory/channels/'.$mine->id.'/sign-in', '/inventory/channels/connect/ebay'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/inventory/channels/'.$mine->id.'/keep-sold-out')->assertNotFound();
        $this->actingAs($this->boss)->get('/platform/marketplaces')->assertOk()->assertSee('They see it once you switch it on above.');
    }

    public function test_a_seller_signs_in_at_etsy_with_a_proof(): void
    {
        $this->actingAs($this->owner);
        $this->marketplaceApp('etsy');
        $shop = 77;
        Http::fake(function (Request $r) use (&$shop) {
            return match (true) {
                str_contains($r->url(), 'oauth/token') => Http::response(['access_token' => '5.t', 'expires_in' => 3600, 'refresh_token' => '5.r']),
                str_ends_with($r->url(), '/users/me') => Http::response(['user_id' => 5, 'shop_id' => $shop]),
                str_ends_with($r->url(), '/shops/77') => Http::response(['shop_name' => 'AshaRings', 'currency_code' => 'EUR']),
                default => $this->fail($r->url()),
            };
        });
        $asked = $this->leave('/inventory/channels/sign-in/etsy/start');
        $address = route('inventory.channels.sign-in.back', 'etsy');
        $this->assertSame(['https://www.etsy.com/oauth/connect', 'S256', $address, 'shops_r listings_r listings_w transactions_r'], [$asked['to'], $asked['code_challenge_method'], $asked['redirect_uri'], $asked['scope']]);
        $this->get('/inventory/channels/sign-in/etsy?code=c&state='.$asked['state'])->assertSessionHasNoErrors();
        $token = collect(Http::recorded())->first(fn ($pair) => str_contains($pair[0]->url(), 'oauth/token'))[0];
        $this->assertSame([$asked['code_challenge'], $address], [rtrim(strtr(base64_encode(hash('sha256', $token['code_verifier'], true)), '+/', '-_'), '='), $token['redirect_uri']]);
        $channel = Channel::query()->sole();
        $this->assertSame(['AshaRings', '77', 'EUR'], [$channel->name, $channel->setting('account'), $channel->setting('currency')]);
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('is a trademark of Etsy, Inc.');
        // An account that only buys.
        $shop = null;
        $asked = $this->leave('/inventory/channels/sign-in/etsy/start');
        $this->get('/inventory/channels/sign-in/etsy?code=c&state='.$asked['state'])->assertSessionHasErrors(['sign_in' => 'This Etsy account has no shop. Sign in with the account you sell with.']);
    }

    public function test_a_seller_signs_in_at_walmart(): void
    {
        $this->actingAs($this->owner);
        $this->marketplaceApp('walmart');
        $stock = 'full_access';
        Http::fake(function (Request $r) use (&$stock) {
            return match (true) {
                str_ends_with($r->url(), '/v3/token') => Http::response(['access_token' => 'wm', 'expires_in' => 900, 'refresh_token' => 'wmr']),
                str_ends_with($r->url(), '/v3/token/detail') => Http::response(['is_valid' => true, 'scopes' => ['item' => 'view_only', 'inventory' => $stock, 'orders' => 'full_access', 'price' => 'no_access']]),
                str_ends_with($r->url(), '/shipnodes') => Http::response([['shipNode' => 'W0', 'shipNodeName' => 'Closed', 'status' => 'INACTIVE', 'nodeType' => 'PHYSICAL'], ['shipNode' => 'W3', 'shipNodeName' => 'Helper', 'status' => 'ACTIVE', 'nodeType' => '3PL'], ['shipNode' => 'W1', 'shipNodeName' => 'Dallas', 'status' => 'ACTIVE', 'nodeType' => 'PHYSICAL']]),
                default => $this->fail($r->url()),
            };
        });
        $asked = $this->leave('/inventory/channels/sign-in/walmart/start');
        $this->assertSame(['https://login.account.wal-mart.com/authorize', 'seller', 'walmart-app-id', route('inventory.channels.sign-in.back', 'walmart')], [$asked['to'], $asked['clientType'], $asked['clientId'], $asked['redirectUri']]);
        $this->get('/inventory/channels/sign-in/walmart?code=c&type=auth&clientId=walmart-app-id&state='.$asked['state'])->assertSessionHasErrors('sign_in');
        $asked = $this->leave('/inventory/channels/sign-in/walmart/start');
        $this->get('/inventory/channels/sign-in/walmart?code=c&type=auth&sellerId=10001&state='.$asked['state'])->assertSessionHasNoErrors();
        $channel = Channel::query()->sole();
        $this->assertSame(['Walmart', '10001', 'W1', 'Dallas', ['refresh_token' => 'wmr', 'seller_id' => '10001']], [$channel->name, $channel->setting('account'), $channel->setting('location_id'), $channel->setting('location_name'), $channel->credentials]);
        $channel->delete();
        $stock = 'no_access';
        $asked = $this->leave('/inventory/channels/sign-in/walmart/start');
        $this->get('/inventory/channels/sign-in/walmart?code=c&sellerId=10001&state='.$asked['state'])->assertSessionHasErrors(['sign_in' => 'Walmart did not give us access to your stock. Connect again and allow it.']);
        $this->assertSame(0, Channel::query()->count());
    }

    public function test_our_own_wrong_keys_are_not_blamed_on_the_seller(): void
    {
        $this->actingAs($this->owner);
        $this->marketplaceApp('ebay');
        Http::fake(['https://api.ebay.com/identity/v1/oauth2/token' => Http::sequence()->push(['error' => 'invalid_client'], 401)->push(['error' => 'invalid_grant'], 400)]);
        $state = $this->leave('/inventory/channels/sign-in/ebay/start')['state'];
        $this->get('/inventory/channels/sign-in/ebay?code=x&state='.$state)->assertSessionHasErrors('sign_in');
        $this->assertStringContainsString('ours to fix', session('errors')->first('sign_in'));
        $state = $this->leave('/inventory/channels/sign-in/ebay/start')['state'];
        $this->get('/inventory/channels/sign-in/ebay?code=x&state='.$state)->assertSessionHasErrors(['sign_in' => 'eBay did not accept this sign-in. Try again.']);
        $this->actingAs($this->boss)->get('/platform/marketplaces')->assertOk()->assertSee('The marketplace refuses these keys')->assertSee('did not accept the keys of your app today');
    }

    // ---- eBay: a closed account ---------------------------------------------------------------

    public function test_ebay_can_check_the_address_for_closed_accounts(): void
    {
        $this->switches(['inventory']);
        $token = app(EbayNotices::class)->token();
        $this->getJson('/webhooks/ebay-account-deletion?challenge_code=abc123')->assertOk()->assertExactJson(['challengeResponse' => hash('sha256', 'abc123'.$token.route('marketplaces.ebay.deletion'))])->assertCookieMissing(config('session.cookie'));
        $this->get('/webhooks/ebay-account-deletion')->assertStatus(400);
        $this->get('/webhooks/ebay-account-deletion?challenge_code[]=x')->assertStatus(400);
    }

    public function test_a_closed_ebay_account_is_forgotten_and_a_forged_notice_is_not_believed(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($key, (string) openssl_error_string());
        $public = str_replace("\n", '', openssl_pkey_get_details($key)['key']);
        $gone = $this->channel('ebay', ['name' => 'asha-shop', 'settings' => ['account' => 'U-1']]);
        $this->listing($gone, 'MUG', $mug = $this->item('MUG', 3), 3);
        $stays = $this->channel('ebay', ['name' => 'other', 'settings' => ['account' => 'U-2']]);
        $byFile = $this->channel('ebay', ['name' => 'asha-shop', 'settings' => null]);
        $past = $this->channel('ebay', ['name' => 'asha-shop', 'settings' => null, 'removed_at' => now()->subYear(), 'status' => Channel::PAUSED]);
        $notice = fn (string $id, string $name) => json_encode(['metadata' => ['topic' => 'MARKETPLACE_ACCOUNT_DELETION', 'schemaVersion' => '1.0'], 'notification' => ['notificationId' => 'n/1', 'data' => ['username' => $name, 'userId' => $id, 'eiasToken' => 'e==']]], JSON_UNESCAPED_SLASHES);
        $send = function (string $body, ?string $signature, string $kid = 'key-12345678') {
            return $this->call('POST', '/webhooks/ebay-account-deletion', [], [], [], ['CONTENT_TYPE' => 'application/json'] + ($signature === null ? [] : ['HTTP_X_EBAY_SIGNATURE' => base64_encode(json_encode(['alg' => 'ecdsa', 'kid' => $kid, 'signature' => $signature, 'digest' => 'SHA1']))]), $body);
        };
        $sign = function (string $body) use ($key): string {
            openssl_sign($body, $signature, $key, OPENSSL_ALGO_SHA1);

            return base64_encode($signature);
        };
        $body = $notice('U-1', 'asha-shop');
        // Without our keys nobody can be checked, so eBay has to come back later.
        $send($body, $sign($body))->assertStatus(503);
        $this->marketplaceApp('ebay');
        Http::fake([
            'https://api.ebay.com/identity/v1/oauth2/token' => Http::response(['access_token' => 'app', 'expires_in' => 7200]),
            'https://api.ebay.com/commerce/notification/v1/public_key/key-12345678' => Http::response(['key' => $public, 'algorithm' => 'ECDSA', 'digest' => 'SHA1']),
            'https://api.ebay.com/commerce/notification/v1/public_key/*' => Http::response(['errors' => [['message' => 'Not found']]], 404),
        ]);
        $send($body, null)->assertStatus(412);
        $send($body, $sign($notice('U-9', 'x')))->assertStatus(412);
        $send($body, $sign($body), 'unknown-key')->assertStatus(412);
        $send($body, $sign($body), '../../evil')->assertStatus(412);
        $send($body, 'not base64 !')->assertStatus(412);
        $this->assertSame(3, Channel::query()->connected()->count());
        $send($body, $sign($body))->assertNoContent();
        $this->assertSame(['eBay', null, null, 0], [$gone->refresh()->name, $gone->credentials, $gone->settings, $gone->listings()->count()]);
        $this->assertNotNull($gone->removed_at);
        $this->assertSame('eBay', $past->refresh()->name);
        $this->assertSame([['other', null], ['asha-shop', null]], [[$stays->refresh()->name, $stays->removed_at], [$byFile->refresh()->name, $byFile->removed_at]]);
        // Their own stock is theirs and stays.
        $this->assertSame(3, $mug->refresh()->on_hand);
        // Somebody else's account, and one without a name, change nothing. The key is asked for once an hour.
        $asked = count(Http::recorded());
        foreach ([$notice('U-77', 'stranger'), $notice('', '')] as $other) {
            $send($other, $sign($other))->assertNoContent();
        }
        $this->assertCount($asked, Http::recorded());
        $this->assertSame(2, Channel::query()->connected()->count());
    }

    public function test_made_up_signatures_do_not_keep_ebay_busy(): void
    {
        $this->marketplaceApp('ebay');
        Http::fake(['https://api.ebay.com/identity/*' => Http::response(['access_token' => 'app', 'expires_in' => 7200]), 'https://api.ebay.com/commerce/*' => Http::response([], 404)]);
        $codes = [];
        for ($i = 0; $i < 33; $i++) {
            $codes[] = $this->call('POST', '/webhooks/ebay-account-deletion', [], [], [], ['HTTP_X_EBAY_SIGNATURE' => base64_encode(json_encode(['kid' => 'made-up-'.$i, 'signature' => 'AAAA']))], '{}')->status();
        }
        $this->assertSame([412 => 30, 503 => 3], array_count_values($codes));
    }
}

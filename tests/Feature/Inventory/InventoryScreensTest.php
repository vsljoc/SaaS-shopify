<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\SyncInventoryChannel;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Platform\MarketplaceCatalog;
use App\Services\Inventory\OrderBook;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** What sellers and the platform owner see and do. */
final class InventoryScreensTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->owner);
    }

    // ---- Products -----------------------------------------------------------------------------

    public function test_an_empty_inventory_says_how_to_begin_and_takes_a_product(): void
    {
        $this->get('/inventory')->assertOk()->assertSee('Start with one of your stores')->assertSee('aria-current="page"', false);
        $this->post('/inventory?workspace='.$this->workspace->id, ['name' => ' Blue mug ', 'sku' => 'MUG', 'on_hand' => 12, 'cost' => '120.50', 'buffer' => 2, 'low_at' => 3])->assertSessionHasNoErrors()->assertRedirect();
        $item = Item::query()->sole();
        $this->assertSame(['Blue mug', 12, 12050, 2, 10], [$item->name, $item->on_hand, $item->cost_minor, $item->buffer, $item->available()]);
        $this->get('/inventory')->assertOk()->assertSee('Blue mug')->assertSee('Nowhere yet')->assertSee('In stock')->assertSee('2 kept back');
        $this->get('/inventory/products/'.$item->id)->assertOk()->assertSee('Starting stock')->assertSee('Offered everywhere');
        $this->post('/inventory?workspace='.$this->workspace->id, ['name' => 'Other', 'sku' => 'mug', 'on_hand' => 1])->assertSessionHasErrors(['sku' => 'Blue mug already has this SKU.']);
        $this->post('/inventory?workspace='.$this->workspace->id, ['name' => 'Other', 'sku' => 'X', 'on_hand' => -1])->assertSessionHasErrors('on_hand');
        $this->assertHistoryAddsUp();
    }

    public function test_changing_the_stock_tells_the_channels(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'MUG', $item, 10);
        $url = '/inventory/products/'.$item->id;
        $this->post($url.'/stock', ['reason' => 'received', 'pieces' => 5, 'note' => 'Box 3'])->assertSessionHasNoErrors();
        $this->assertSame(15, $item->refresh()->on_hand);
        Queue::assertPushed(SyncInventoryChannel::class, fn ($job) => $job->channelId === $channel->id);
        $this->post($url.'/stock', ['reason' => 'damaged', 'pieces' => 2]);
        $this->assertSame(13, $item->refresh()->on_hand);
        $this->post($url.'/stock', ['reason' => 'damaged', 'pieces' => 0])->assertSessionHasErrors('pieces');
        $this->post($url.'/stock', ['reason' => 'sale', 'pieces' => 1])->assertSessionHasErrors('reason');
        // The page showed 13, meanwhile one was sold: counting 20 means 19 now.
        $this->book->move($item->id, Movement::SALE, -1);
        $this->post($url.'/stock', ['reason' => 'count', 'pieces' => 20, 'was' => 13])->assertSessionHasNoErrors();
        $this->assertSame(19, $item->refresh()->on_hand);
        $this->get($url)->assertOk()->assertSee('Box 3')->assertSee('Asha');
        $this->assertHistoryAddsUp();
    }

    public function test_the_buffer_and_the_archive_change_what_channels_are_offered(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'MUG', $item, 10);
        $this->put('/inventory/products/'.$item->id, ['name' => 'Mug', 'sku' => 'MUG', 'buffer' => 4, 'low_at' => 0])->assertSessionHasNoErrors();
        $this->assertSame(6, (int) Listing::query()->outOfStep()->sole()->target);
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        $this->post('/inventory/products/'.$item->id.'/archive')->assertRedirect();
        $this->assertSame(0, (int) Listing::query()->outOfStep()->sole()->target);
        $this->get('/inventory')->assertOk()->assertDontSee('Product MUG');
        $this->get('/inventory?show=archived')->assertOk()->assertSee('>Mug</a>', false);
        $this->post('/inventory/products/'.$item->id.'/archive');
        $this->assertNull($item->refresh()->archived_at);
    }

    public function test_lists_filter_and_search(): void
    {
        $this->item('LOW', 2);
        $this->item('OUT', 0);
        $this->item('MANY%', 50, ['name' => 'Tea 100%']);
        $minus = $this->item('MINUS', 0);
        $this->book->move($minus->id, Movement::DAMAGED, -3);
        foreach (['low' => 'LOW', 'out' => 'OUT', 'oversold' => 'MINUS'] as $show => $sku) {
            $page = $this->get('/inventory?show='.$show)->assertOk()->assertSee('Product '.$sku.'</a>', false);
            $this->assertSame($show === 'out' ? 2 : 1, substr_count((string) $page->getContent(), 'class="id-cell"'), $show);
        }
        $this->get('/inventory?q='.urlencode('100% tea'))->assertOk()->assertSee('Tea 100%')->assertDontSee('Product LOW');
        $this->get('/inventory?show=nonsense')->assertSessionHasErrors('show');
    }

    // ---- Who may ------------------------------------------------------------------------------

    public function test_only_owners_and_admins_of_the_workspace_get_in(): void
    {
        $item = $this->item('MUG', 10);
        $channel = $this->channel('amazon');
        $listing = $this->listing($channel, 'MUG', null, 10);
        $stranger = $this->user('Mallory', 'mallory@example.test');
        $this->workspaceFor($stranger, 'Mallory Ltd');
        $editor = $this->user('Ed', 'ed@example.test');
        $this->member($editor, $this->workspace->id, 'editor');
        foreach ([$stranger, $editor] as $person) {
            $this->actingAs($person);
            foreach (['products/'.$item->id, 'channels/'.$channel->id, 'channels/'.$channel->id.'/stock-file'] as $path) {
                $this->get('/inventory/'.$path)->assertNotFound();
            }
            foreach (['?workspace=', '/orders?workspace=', '/history?workspace=', '/history/export?workspace=', '/channels?workspace='] as $path) {
                $this->assertContains($this->get('/inventory'.$path.$this->workspace->id)->status(), [403, 404], $path);
            }
            $this->post('/inventory/products/'.$item->id.'/stock', ['reason' => 'received', 'pieces' => 5])->assertNotFound();
            $this->put('/inventory/products/'.$item->id, ['name' => 'x', 'sku' => 'x'])->assertNotFound();
            foreach (['start' => ['side' => 'ours'], 'pause' => [], 'read' => [], 'listings/add' => [], 'listings/'.$listing->id => ['do' => 'new']] as $path => $data) {
                $this->post('/inventory/channels/'.$channel->id.'/'.$path, $data)->assertNotFound();
            }
            $this->delete('/inventory/channels/'.$channel->id)->assertNotFound();
        }
        $this->get('/inventory')->assertOk()->assertSee('Only owners and admins manage the stock');
        $this->assertSame(10, $item->refresh()->on_hand);
        $admin = $this->user('Ada', 'ada@example.test');
        $this->member($admin, $this->workspace->id, 'admin');
        $this->actingAs($admin)->get('/inventory')->assertOk()->assertSee('Product MUG');
    }

    public function test_the_stock_is_found_again_from_any_of_the_owners_workspaces(): void
    {
        DB::table('workspaces')->where('id', $this->workspace->id)->update(['name' => 'Zebra']);
        $first = $this->workspaceFor($this->owner, 'Alpha');
        $this->item('MUG', 10);
        $this->get('/inventory')->assertOk()->assertSee('Product MUG')->assertDontSee('id="account-switch"', false);
        // Somebody else's inventory this person helps with can be chosen.
        $friend = $this->user('Fay', 'fay@example.test');
        $other = $this->workspaceFor($friend, 'Fay Shop');
        $this->member($this->owner, $other->id, 'admin');
        $this->get('/inventory')->assertOk()->assertSee('Product MUG')->assertSee('id="account-switch"', false)->assertSee('>Fay<', false)->assertDontSee('Fay Shop')->assertDontSee('>Alpha<', false);
        $this->get('/inventory?workspace='.$other->id)->assertOk()->assertDontSee('Product MUG');
        $this->get('/inventory?workspace='.$first->id)->assertOk();
        $this->get('/inventory?workspace=1%27')->assertSessionHasErrors('workspace');
    }

    // ---- Channels -----------------------------------------------------------------------------

    public function test_every_marketplace_can_be_opened_and_file_ones_set_up(): void
    {
        $page = $this->get('/inventory/channels')->assertOk()->assertSee('Connected directly')->assertSee('By file');
        foreach (MarketplaceCatalog::all() as $kind => $market) {
            $page->assertSee($market['label']);
            $this->get('/inventory/channels/connect/'.$kind)->assertOk();
        }
        $this->get('/inventory/channels/connect/nowhere')->assertNotFound();
        $this->post('/inventory/channels/connect/meesho?workspace='.$this->workspace->id, ['name' => ''])->assertRedirect();
        $channel = Channel::query()->sole();
        $this->assertSame(['Meesho', 'active', true], [$channel->name, $channel->status, $channel->isByFile()]);
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Their stock sheet')->assertDontSee('Change the keys');
        Queue::assertNothingPushed();
    }

    public function test_keys_are_tried_before_they_are_saved_and_never_shown(): void
    {
        $keys = $this->keys('shopify');
        $answer = 401;
        Http::fake(function (Request $r) use (&$answer) {
            return match (true) {
                $answer !== 200 => Http::response([], $answer),
                str_contains($r->url(), 'access_token') => Http::response(['access_token' => 'shp', 'expires_in' => 86399]),
                default => Http::response(['data' => ['shop' => ['name' => 'Asha on Shopify', 'currencyCode' => 'INR'], 'locations' => ['nodes' => [['id' => 'L1', 'name' => 'Back room', 'fulfillsOnlineOrders' => false], ['id' => 'L2', 'name' => 'Pune', 'fulfillsOnlineOrders' => true]]]]]),
            };
        });
        $url = '/inventory/channels/connect/shopify';
        $this->post($url, ['shop' => 'evil.example.com'] + $keys)->assertSessionHasErrors('shop');
        $this->post($url, ['shop' => $keys['shop']])->assertSessionHasErrors(['client_id', 'client_secret']);
        Http::assertNothingSent();
        $this->from($url)->post($url, $keys)->assertSessionHasErrors('shop');
        $this->assertSame(0, Channel::query()->count());
        $this->assertNull(session()->getOldInput('client_secret'));
        $this->get($url)->assertOk()->assertSee('asha.myshopify.com')->assertSee('did not accept the keys')->assertDontSee('sh-secret');
        $answer = 200;
        $this->post($url, $keys)->assertSessionHasNoErrors()->assertRedirect();
        $channel = Channel::query()->sole();
        $this->assertSame(['Asha on Shopify', 'review', 'L2'], [$channel->name, $channel->status, $channel->setting('location_id')]);
        Queue::assertPushed(SyncInventoryChannel::class, 1);
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Reading your listings')->assertDontSee('sh-secret');
        // One account feeds from one stock only.
        $this->post($url, $keys)->assertSessionHasErrors(['shop' => 'This account is already connected to an inventory.']);
        // New keys for another account are not taken.
        $this->put('/inventory/channels/'.$channel->id.'/keys', ['shop' => 'other.myshopify.com'] + $keys)->assertSessionHasErrors('shop');
        $this->assertSame('asha.myshopify.com', $channel->refresh()->credentials['shop']);
        $channel->update(['status' => Channel::PROBLEM, 'last_error' => 'Keys', 'counting_from' => now()]);
        $this->put('/inventory/channels/'.$channel->id.'/keys', ['client_secret' => 'newer'] + $keys)->assertSessionHasNoErrors();
        $this->assertSame(['active', null, 'newer'], [$channel->refresh()->status, $channel->last_error, $channel->credentials['client_secret']]);
    }

    public function test_starting_with_our_numbers_sends_every_number_once(): void
    {
        [$channel, $a, $b] = $this->reviewed();
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Compare, then start')->assertSee('whose numbers are right')->assertSee('Listing A')->assertDontSee('Listing B');
        $this->post('/inventory/channels/'.$channel->id.'/start')->assertSessionHasErrors('side');
        $this->post('/inventory/channels/'.$channel->id.'/start', ['side' => 'ours'])->assertSessionHasNoErrors();
        $this->assertSame([5, 7], [$a->refresh()->on_hand, $b->refresh()->on_hand]);
        $this->assertSame([null, null, 3], Listing::query()->orderBy('id')->pluck('quantity')->all(), 'the unlinked one keeps its number');
        $channel->refresh();
        $this->assertTrue($channel->isActive() && $channel->counting_from->equalTo(now()));
        Queue::assertPushed(SyncInventoryChannel::class);
        $this->post('/inventory/channels/'.$channel->id.'/start', ['side' => 'ours'])->assertStatus(422);
    }

    public function test_starting_with_their_numbers_needs_a_fresh_reading_and_moves_the_stock(): void
    {
        [$channel, $a, $b] = $this->reviewed();
        $a->update(['buffer' => 2]);
        $other = $this->channel('flipkart');
        $this->listing($other, 'A', $a, 3);
        $this->post('/inventory/channels/'.$channel->id.'/start', ['side' => 'theirs'])->assertSessionHasErrors('side');
        $this->assertSame('review', $channel->refresh()->status);
        $this->assertNotNull($channel->setting('reading'));
        $read = now()->subMinutes(5);
        $channel->update(['listings_read_at' => $read, 'settings' => ['account' => 'x']]);
        $this->post('/inventory/channels/'.$channel->id.'/start', ['side' => 'theirs'])->assertSessionHasNoErrors();
        $this->assertSame([22, 7], [$a->refresh()->on_hand, $b->refresh()->on_hand]);
        $this->assertTrue($channel->refresh()->counting_from->equalTo($read), 'sales since the reading still count');
        Queue::assertPushed(SyncInventoryChannel::class, fn ($job) => $job->channelId === $other->id);
        $this->assertHistoryAddsUp();
    }

    public function test_listings_are_linked_unlinked_and_added(): void
    {
        [$channel, $a] = $this->reviewed();
        $channel->update(['status' => Channel::ACTIVE, 'counting_from' => now()->subDay(), 'listings_read_at' => now()]);
        $c = Listing::query()->where('sku', 'C')->sole();
        $twin = $this->listing($channel, 'c', null, 8, ['external_id' => 'c2']);
        app(OrderBook::class)->record($channel, $this->order('O', [['sku' => 'C', 'quantity' => 1, 'listings' => ['C']]]));
        $url = '/inventory/channels/'.$channel->id.'/listings/';
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('Add all 2 unlinked as products')->assertSee('list="inv-skus"', false);
        $this->post($url.$c->id, ['do' => 'link', 'sku' => 'nothing'])->assertSessionHasErrors('sku');
        $this->post($url.$c->id, ['do' => 'link', 'sku' => 'a'])->assertSessionHasNoErrors();
        $this->assertSame($a->id, $c->refresh()->item_id);
        $this->assertSame(4, $a->refresh()->on_hand, 'the sale made before linking counts');
        $this->post($url.$c->id, ['do' => 'unlink']);
        $this->assertNull($c->refresh()->item_id);
        $this->post('/inventory/channels/'.$channel->id.'/listings/add')->assertSessionHas('status', '1 product added to your stock.');
        $item = Item::query()->where('sku', 'C')->sole();
        $this->assertSame([$item->id, $item->id, 3], [$c->refresh()->item_id, $twin->refresh()->item_id, $item->on_hand]);
        $elsewhere = $this->listing($this->channel('flipkart'), 'Z', null, 1);
        $this->post($url.$elsewhere->id, ['do' => 'new'])->assertNotFound();
        $this->assertHistoryAddsUp();
    }

    public function test_a_product_made_from_a_listing_starts_with_the_number_it_shows(): void
    {
        [$channel, $a] = $this->reviewed();
        $channel->update(['status' => Channel::ACTIVE, 'counting_from' => now()->subDay(), 'listings_read_at' => now()->subMinutes(10)]);
        $c = Listing::query()->where('sku', 'C')->sole();
        $url = '/inventory/channels/'.$channel->id.'/listings/'.$c->id;
        $this->post($url, ['do' => 'link', 'sku' => 'A']);
        app(OrderBook::class)->record($channel, $this->order('O', [['sku' => 'C', 'quantity' => 1, 'listings' => ['C']]]));
        $this->assertSame([null, 2, 4], [$c->refresh()->quantity, $c->shown, $a->refresh()->on_hand], 'one sold there since we read the number');
        $this->post($url, ['do' => 'unlink']);
        $this->post($url, ['do' => 'new'])->assertSessionHasNoErrors();
        $this->assertSame(2, Item::query()->where('sku', 'C')->sole()->on_hand);
        $this->assertHistoryAddsUp();
    }

    public function test_pause_resume_and_disconnect(): void
    {
        $item = $this->item('A', 5);
        $channel = $this->channel('amazon', ['access_token' => 'tok']);
        $this->listing($channel, 'A', $item, 5);
        app(OrderBook::class)->record($channel, $this->order('O', [['sku' => 'A', 'quantity' => 1]]));
        $url = '/inventory/channels/'.$channel->id;
        $this->post($url.'/pause')->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Go on');
        $this->post($url.'/resume')->assertRedirect();
        $this->assertSame('review', $channel->refresh()->status);
        $this->post($url.'/resume')->assertStatus(422);
        $this->delete($url)->assertRedirect();
        $row = DB::table('inv_channels')->where('id', $channel->id)->first();
        $this->assertSame([null, null, null], [$row->credentials, $row->access_token, $row->settings]);
        $this->assertNotNull($row->removed_at);
        $this->get($url)->assertNotFound();
        $this->delete($url)->assertNotFound();
        $this->assertSame([1, 4], [Order::query()->count(), $item->refresh()->on_hand]);
        $this->get('/inventory/orders')->assertOk()->assertSee('O')->assertSee('Product A');
        $this->get('/inventory/history')->assertOk()->assertSee('Amazon (disconnected)')->assertSee('Order O');
        $this->get('/inventory/products/'.$item->id)->assertOk();
        // The same account can come back.
        Http::fake(['api.amazon.com/*' => Http::response(['access_token' => 't', 'expires_in' => 3600]), '*' => Http::response(['items' => []])]);
        $this->post('/inventory/channels/connect/amazon', $this->keys('amazon'))->assertSessionHasNoErrors();
        $this->assertSame('Amazon IN', Channel::query()->connected()->sole()->name);
    }

    public function test_history_and_orders_filter_and_export_without_formulas(): void
    {
        $item = $this->item('A', 5, ['name' => '=HYPERLINK("x")', 'cost_minor' => 1000]);
        $channel = $this->channel('amazon');
        $this->listing($channel, 'A', $item, 5);
        app(OrderBook::class)->record($channel, $this->order('ORD-77', [['sku' => 'A', 'quantity' => 2]]));
        $this->get('/inventory/orders?q=ord-7')->assertOk()->assertSee('ORD-77');
        $this->get('/inventory/orders?q=zzz')->assertOk()->assertSee('No order matches');
        $this->get('/inventory/history?kind=sale&channel='.$channel->id)->assertOk()->assertSee('ORD-77')->assertDontSee('Starting stock</td>', false);
        $csv = $this->get('/inventory/history/export?kind=sale')->assertOk()->streamedContent();
        $lines = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), array_filter(explode("\n", substr($csv, 3))));
        $this->assertCount(2, $lines);
        $this->assertSame(['A', '\'=HYPERLINK("x")', 'Sold', '-2', '3', 'Amazon', 'ORD-77', '500', '10', 'INR'], array_slice($lines[1], 2, 10));
    }

    // ---- Files --------------------------------------------------------------------------------

    public function test_a_marketplaces_own_sheet_comes_back_with_our_stock(): void
    {
        $this->item('MUG-1', 10, ['buffer' => 1]);
        $cup = $this->item('CUP', 4);
        $channel = $this->channel('meesho', ['credentials' => null]);
        $this->listing($channel, 'cup-meesho', $cup, null);
        $sheet = "\xEF\xBB\xBFDo not change the columns,,,\nProduct Name,SKU ID,Your Stock Count,Price\n\"Mug, blue\",mug-1,2,\"1,200\"\nCup,CUP-MEESHO,,300\nVase,VASE,7,=1+1\n,,,\n";
        $answer = $this->post('/inventory/channels/'.$channel->id.'/stock-sheet', ['file' => UploadedFile::fake()->createWithContent('stock.csv', $sheet)])->assertOk()->assertDownload();
        $this->assertSame("\"Do not change the columns\",,,\n\"Product Name\",\"SKU ID\",\"Your Stock Count\",Price\n\"Mug, blue\",mug-1,9,\"1,200\"\nCup,CUP-MEESHO,4,300\nVase,VASE,7,=1+1\n,,,\n", $answer->streamedContent());
        $this->assertStringContainsString('2 rows filled in. Not in your stock: VASE.', session('status'));
        // Other column names can be typed in.
        $odd = UploadedFile::fake()->createWithContent('stock.csv', "Item;Left\nCUP;0\n");
        $this->post('/inventory/channels/'.$channel->id.'/stock-sheet', ['file' => $odd])->assertSessionHasErrors('file');
        $answer = $this->post('/inventory/channels/'.$channel->id.'/stock-sheet', ['file' => $odd, 'sku_column' => 'item', 'stock_column' => 'LEFT'])->assertOk();
        $this->assertSame("Item;Left\nCUP;4\n", $answer->streamedContent());
        foreach (["PK\x03\x04zip" => 'Excel', "SKU,Stock\nNOPE,1\n" => 'None of the SKUs', '' => 'columns'] as $content => $message) {
            $this->post('/inventory/channels/'.$channel->id.'/stock-sheet', ['file' => UploadedFile::fake()->createWithContent('stock.csv', $content)])->assertSessionHasErrors('file');
            $this->assertStringContainsString($message, session('errors')->first('file'));
        }
        $list = $this->get('/inventory/channels/'.$channel->id.'/stock-file')->assertOk()->streamedContent();
        $this->assertStringContainsString("cup-meesho,\"Product CUP\",4\n", $list);
        $this->assertStringContainsString("MUG-1,\"Product MUG-1\",9\n", $list);
    }

    public function test_an_order_file_counts_once(): void
    {
        $mug = $this->item('MUG', 10);
        $channel = $this->channel('meesho', ['credentials' => null, 'counting_from' => now()->subHours(2)]);
        $file = fn (string $rows) => ['file' => UploadedFile::fake()->createWithContent('orders.csv', "Sub Order No,Order Date,SKU,Product Name,Quantity,Supplier Discounted Price (Incl GST and Commision),Order Status\n".$rows)];
        $url = '/inventory/channels/'.$channel->id.'/order-file';
        $rows = "S1,2027-01-04,MUG,Mug,2,\"1,250.50\",READY_TO_SHIP\nS2,03/01/2027,MUG,Mug,1,100,DELIVERED\nS3,04-01-2027,VASE,Vase,1,300,PENDING\n,2027-01-04,MUG,Mug,1,1,x\n";
        $this->post($url, $file($rows))->assertSessionHasNoErrors();
        $this->assertSame('3 new orders, 0 already known. 1 from before you connected: kept, but not taken off your stock. 1 row without an order number, SKU or quantity skipped. Not in your stock: VASE.', session('status'));
        $this->assertSame(8, $mug->refresh()->on_hand);
        $this->post($url, $file($rows));
        $this->assertStringStartsWith('0 new orders, 3 already known.', session('status'));
        $this->assertSame(['S1' => 'open', 'S2' => 'shipped', 'S3' => 'open'], Order::query()->orderBy('number')->pluck('status', 'number')->all());
        $this->assertSame(8, $mug->refresh()->on_hand);
        $this->post($url, $file("S1,2027-01-04,MUG,Mug,2,1,CANCELLED\n"));
        $this->assertSame(10, $mug->refresh()->on_hand);
        // Spreadsheets write whole numbers as 2.0; a minus is a return, not a sale.
        $this->post($url, $file("S5,2027-01-04,MUG,Mug,2.0,\"Rs. 1,250.50\",PENDING\nS6,2027-01-04,MUG,Mug,-3,1,PENDING\n"));
        $this->assertSame(8, $mug->refresh()->on_hand);
        $this->assertSame(125050, (int) \App\Models\Inventory\OrderLine::query()->where('sku', 'MUG')->latest('id')->value('unit_price_minor'));
        $this->post($url, $file("S5,2027-01-04,MUG,Mug,2.0,1,CANCELLED\n"));
        $this->assertSame(10, $mug->refresh()->on_hand);
        $this->assertSame('cancelled', Order::query()->first()->status);
        $this->post($url, $file("S9,99.99.2027,MUG,Mug,2,1,NEW\n"))->assertSessionHasErrors('file');
        // The unknown one is listed, and counts once it is linked.
        $vase = $this->item('V', 5);
        $listing = Listing::query()->where('sku', 'VASE')->sole();
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertSee('VASE')->assertSee('Not linked');
        $this->post('/inventory/channels/'.$channel->id.'/listings/'.$listing->id, ['do' => 'link', 'sku' => 'V']);
        $this->assertSame(4, $vase->refresh()->on_hand);
        $this->assertHistoryAddsUp();
    }

    // ---- The platform owner -------------------------------------------------------------------

    public function test_the_tool_starts_off_and_each_marketplace_has_a_switch(): void
    {
        DB::table('platform_settings')->where('key', 'tools')->delete();
        app()->forgetScopedInstances();
        $this->get('/inventory')->assertNotFound();
        $this->get('/calendar')->assertStatus(500); // The rest is on (its tables are not part of this test).
        $boss = $this->user('Root', 'root@example.test', 'super_admin');
        $page = $this->actingAs($boss)->get('/platform/tools')->assertOk()->assertSee('Inventory')->assertSee('Each marketplace has its own switch under')->assertDontSee('Flipkart')->assertSee('Not changed yet.');
        $this->assertStringNotContainsString('value="inventory" checked', preg_replace('/\s+/', ' ', (string) $page->getContent()));
        $this->put('/platform/tools', ['shown' => ['inventory', 'mcp'], 'on' => ['inventory', 'mcp']])->assertSessionHasNoErrors();
        app()->forgetScopedInstances();
        $markets = array_map(static fn (string $kind): string => 'inventory.'.$kind, array_keys(\App\Platform\MarketplaceCatalog::all()));
        $this->put('/platform/marketplaces', ['shown' => $markets, 'on' => array_values(array_diff($markets, ['inventory.flipkart', 'inventory.meesho']))])->assertSessionHasNoErrors();
        app()->forgetScopedInstances();
        $flipkart = $this->channel('flipkart');
        $this->actingAs($this->owner)->get('/inventory/channels')->assertOk()->assertSee('Amazon')->assertSee('Not available right now')->assertDontSee('Connect<span class="sr-only"> Flipkart', false)->assertDontSee('Connect<span class="sr-only"> Meesho', false);
        $this->get('/inventory/channels/connect/flipkart')->assertNotFound();
        $this->post('/inventory/channels/connect/meesho')->assertNotFound();
        $this->get('/inventory/channels/'.$flipkart->id)->assertNotFound();
        $this->get('/inventory/channels/connect/amazon')->assertOk();
        // The choice stays as it is when something else is changed later.
        $saved = json_decode((string) DB::table('platform_settings')->where('key', 'tools')->value('value'), true);
        $this->assertSame([['inventory.meesho'], ['inventory', 'inventory.amazon', 'mcp']], [$saved['off'], $saved['on']]);
    }

    /** @return array{0: Channel, 1: Item, 2: Item} an Amazon account that was read: A differs, B agrees, C has no product */
    private function reviewed(): array
    {
        $a = $this->item('A', 5);
        $b = $this->item('B', 7);
        $channel = $this->channel('amazon', ['status' => Channel::REVIEW, 'counting_from' => null, 'listings_read_at' => now()->subHour()]);
        $this->listing($channel, 'A', $a, 20);
        $this->listing($channel, 'B', $b, 7);
        $this->listing($channel, 'C', null, 3);
        $this->book->takeTouched();

        return [$channel, $a, $b];
    }
}

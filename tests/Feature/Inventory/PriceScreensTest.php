<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\SyncInventoryChannel;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\PriceChange;
use App\Services\Attention;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\Prices;
use App\Support\XlsxFile;
use App\Support\XlsxWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

/** What people see and do about prices, and who may. */
final class PriceScreensTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->owner);
    }

    private function sold(Channel $channel, string $sku, ?int $price, ?int $shown, array $item = [], array $listing = []): Listing
    {
        return $this->listing($channel, $sku, $this->item($sku, 5, $item + ['price_minor' => $price, 'currency' => 'INR']), 5, $listing + ['price_minor' => $shown, 'price_currency' => 'INR']);
    }

    private function mark(Channel $channel): string
    {
        $prices = app(Prices::class);

        return $prices->mark($prices->differences($channel->refresh()));
    }

    public function test_from_the_rule_to_the_start(): void
    {
        $channel = $this->channel('amazon', ['listings_read_at' => now()]);
        $mug = $this->sold($channel, 'MUG', 50000, 48000, ['cost_minor' => 30000]);
        $this->sold($channel, 'PEN', 50000, 10000);
        $this->sold($channel, 'FREE', null, 20000);
        $url = '/inventory/prices/'.$channel->id;
        $this->get('/inventory/prices')->assertOk()->assertSee('No rule yet')->assertSee('It keeps the prices it has.')->assertSee('Product MUG');
        $this->get($url)->assertOk()->assertSee('Give it a rule')->assertDontSee('Compare, then start')->assertSee('1 product has no price here yet')->assertDontSee('New price');

        // Strict before anything is saved.
        $this->put($url.'/rule', ['percent' => '-95', 'round' => 'none'])->assertSessionHasErrors(['percent' => 'At most 90% less.']);
        $this->put($url.'/rule', ['percent' => '12', 'round' => 'odd'])->assertSessionHasErrors('round');
        $this->assertNull($channel->refresh()->price_rule);
        $this->put($url.'/rule', ['percent' => '12', 'fixed' => '', 'round' => 'nine'])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame(['percent' => 12, 'fixed_minor' => 0, 'round' => 'nine', 'rates' => [], 'below_cost' => false], $channel->refresh()->price_rule);

        $this->get($url)->assertOk()->assertSee('Your price here, 12% more, ending in 9.')->assertSee('1 price will change')->assertSee('1 needs a look from you first and stays as it is until then.')->assertSee('₹559')->assertSee('+16%')->assertSee('Send 1 price and start');
        $this->get($url.'?show=check')->assertOk()->assertSee('Big change')->assertSee('Yes, ₹559 is right')->assertSee('Yes to all 1');
        $this->post($url.'/start', [])->assertSessionHasErrors('seen');
        $this->post($url.'/start', ['seen' => 'something else'])->assertSessionHasErrors(['prices' => 'Some prices changed while you were looking. Nothing was sent. Compare them again, then start.']);
        $this->assertNull($channel->refresh()->prices_on_at);
        Queue::fake();
        $this->post($url.'/start', ['seen' => $this->mark($channel)])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertNotNull($channel->refresh()->prices_on_at);
        Queue::assertPushed(SyncInventoryChannel::class);
        $this->get($url)->assertOk()->assertSee('Sends your prices')->assertSee('Stop sending')->assertDontSee('Compare, then start');

        // Taking over prices asks nothing of Amazon; stopping leaves everything there.
        $this->post($url.'/take')->assertSessionHas('status', '1 product got a price from Amazon. 1 of them gets a slightly different price there, because its rule rounds.');
        $this->assertSame(17857, Item::query()->where('sku', 'FREE')->value('price_minor'));
        $this->post($url.'/stop')->assertSessionHasNoErrors();
        $this->assertNull($channel->refresh()->prices_on_at);
        $this->put($url.'/rule', ['percent' => '12', 'round' => 'nine'])->assertSessionHas('status', 'Nothing changed: this is the rule Amazon has.');
        $this->assertSame(48000, $mug->refresh()->price_minor);
    }

    public function test_exceptions_are_checked_against_the_marketplace(): void
    {
        $channel = $this->channel('flipkart', ['listings_read_at' => now(), 'price_rule' => ['percent' => 10], 'prices_on_at' => now()]);
        $mug = $this->sold($channel, 'MUG', 50000, 48000, [], ['meta' => ['mrp' => 60000]]);
        $pen = $this->sold($channel, 'PEN', 50000, 10000, [], ['meta' => ['mrp' => 60000]]);
        $bare = $this->sold($channel, 'BARE', 50000, 48000);
        $url = '/inventory/prices/'.$channel->id;
        $this->get($url)->assertOk()->assertSee('To check')->assertSee('No MRP there')->assertSee('Listing BARE');
        $this->get($url.'?show=all')->assertOk()->assertSee('An exception')->assertSee('MRP ₹600');
        $this->post($url.'/listings/'.$mug->id, ['do' => 'own'])->assertSessionHasErrors(['price' => 'Write the price it should have.']);
        $this->post($url.'/listings/'.$mug->id, ['do' => 'own', 'price' => '601'])->assertSessionHasErrors(['price' => 'Its MRP there is ₹600. A price may not be higher.']);
        $this->post($url.'/listings/'.$mug->id, ['do' => 'own', 'price' => '499.50'])->assertSessionHasErrors(['price' => 'Only whole numbers there, without a decimal point.']);
        $this->post($url.'/listings/'.$mug->id, ['do' => 'own', 'price' => '499'])->assertSessionHasNoErrors();
        $this->assertSame([49900, 49900], [$mug->refresh()->own_price_minor, $mug->price_target_minor]);
        $this->post($url.'/listings/'.$mug->id, ['do' => 'keep'])->assertSessionHas('status', 'Listing MUG is left alone: you set its price at Flipkart yourself.');
        $this->post($url.'/listings/'.$mug->id, ['do' => 'follow'])->assertSessionHasNoErrors();
        $this->assertSame([55000, null, false], [$mug->refresh()->price_target_minor, $mug->own_price_minor, $mug->price_kept]);
        app(PriceBook::class)->reckon($channel);
        $this->post($url.'/listings/'.$pen->id, ['do' => 'agree', 'seen' => 54000])->assertSessionHasErrors('prices');
        $this->post($url.'/listings/'.$pen->id, ['do' => 'agree', 'seen' => 55000])->assertSessionHasNoErrors();
        $this->assertNull($pen->refresh()->price_hold);

        // Asked before the form is sent: the same words, and nothing is saved.
        $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'price', 'Accept' => 'application/json'])->post($url.'/listings/'.$mug->id, ['do' => 'own', 'price' => '900'])
            ->assertUnprocessable()->assertJsonPath('errors.price.0', 'Its MRP there is ₹600. A price may not be higher.');
        $this->assertNull($mug->refresh()->own_price_minor);
    }

    public function test_one_price_here_changes_the_price_everywhere(): void
    {
        $plain = $this->channel('amazon', ['price_rule' => [], 'prices_on_at' => now()]);
        $more = $this->channel('flipkart', ['price_rule' => ['percent' => 10], 'prices_on_at' => now()]);
        $mug = $this->sold($plain, 'MUG', 50000, 50000, ['cost_minor' => 30000]);
        $item = $mug->item;
        $this->listing($more, 'MUG', $item, 5, ['price_minor' => 55000, 'price_currency' => 'INR', 'meta' => ['mrp' => 99900]]);
        Queue::fake();
        $this->post('/inventory/prices/products/'.$item->id, ['price' => '0', 'was' => 50000])->assertSessionHasErrors(['price' => 'Write a price above 0.']);
        $this->post('/inventory/prices/products/'.$item->id, ['price' => '520', 'was' => 49000])->assertSessionHasErrors(['price' => 'The price of Product MUG was changed to ₹500 meanwhile. Load the page again, then decide.']);
        Queue::assertNothingPushed();
        $this->post('/inventory/prices/products/'.$item->id, ['price' => '520', 'was' => 50000])->assertSessionHasNoErrors();
        $this->assertSame([52000, 57200], Listing::query()->orderBy('id')->pluck('price_target_minor')->all());
        Queue::assertPushed(SyncInventoryChannel::class, 2);
        $this->get('/inventory/prices')->assertOk()->assertSee('→ ₹572')->assertSee('Your price here, 10% more');
        $this->get('/inventory/prices?show=under')->assertOk()->assertSee('No product matches.');

        // The product form does the same, and keeps who did it.
        $this->put('/inventory/products/'.$item->id, ['name' => 'Mug', 'sku' => 'MUG', 'price' => '250', 'cost' => '300'])->assertSessionHasNoErrors();
        $this->assertSame([['here', 50000, 52000, $this->owner->id], ['here', 52000, 25000, $this->owner->id]], PriceChange::query()->orderBy('id')->get()->map(fn ($c) => [$c->what, $c->old_minor, $c->new_minor, $c->user_id])->all());
        $this->assertSame(['below_cost', 'below_cost'], Listing::query()->orderBy('id')->pluck('price_hold')->all());
        $this->get('/inventory/products/'.$item->id)->assertOk()->assertSee('Price changes')->assertSee('₹520')->assertSee('by Asha');
        $this->get('/inventory/prices?show=check')->assertOk()->assertSee('Below your cost')->assertSee('1 to check');
        $texts = array_column(app(Attention::class)->for($this->owner, collect(), true)['items'], 'text');
        $this->assertContains('1 price for Amazon needs a look', $texts);

        $csv = $this->get('/inventory/prices/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('MUG,Mug,INR,300,250,Amazon,500,INR,250,"Below your cost"', $csv);
    }

    public function test_another_currency_asks_for_its_rate(): void
    {
        $channel = $this->channel('ebay', ['listings_read_at' => now()]);
        $this->sold($channel, 'MUG', 50000, 590, [], ['price_currency' => 'USD']);
        $url = '/inventory/prices/'.$channel->id;
        $this->get($url)->assertOk()->assertSee('How many INR is 1 USD worth?');
        $this->put($url.'/rule', ['round' => 'cents'])->assertSessionHasErrors(['rates.INR_USD' => 'Write how much one is worth.']);
        $this->put($url.'/rule', ['round' => 'cents', 'rates' => ['INR_USD' => '83.5']])->assertSessionHasNoErrors();
        $this->assertSame(599, Listing::query()->sole()->price_target_minor);
        $this->get($url)->assertOk()->assertSee('1 USD is 83.5 INR.')->assertSee('$5.99');
    }

    public function test_a_marketplace_by_file_gets_a_list_and_its_own_sheet(): void
    {
        $channel = $this->channel('meesho', ['price_rule' => null]);
        $mug = $this->item('MUG', 5, ['price_minor' => 50000, 'currency' => 'INR']);
        $this->item('PEN', 5, ['price_minor' => 1250, 'currency' => 'INR']);
        $this->item('FREE', 5);
        $this->listing($channel, 'M-MUG', $mug, null);
        $url = '/inventory/prices/'.$channel->id;
        $this->get($url)->assertOk()->assertSee('It sells in')->assertDontSee('Send your prices')->assertDontSee('Allow prices below my cost');
        $this->put($url.'/rule', ['currency' => 'USD', 'round' => 'none'])->assertSessionHasErrors('rates.INR_USD');
        $this->put($url.'/rule', ['currency' => 'XXX', 'round' => 'none'])->assertSessionHasErrors('currency');
        $this->put($url.'/rule', ['currency' => 'INR', 'percent' => '10', 'round' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [Listing::query()->sole()->price_hold, Listing::query()->sole()->price_target_minor]);
        $this->get('/inventory/prices')->assertOk()->assertSee('₹550 by file')->assertDontSee('To check')->assertDontSee('No price there');
        $this->get($url)->assertOk()->assertSee('Send your prices')->assertSee('₹550')->assertSee('₹13.75')->assertDontSee('Compare, then start');
        $this->assertSame("\xEF\xBB\xBFSKU,Product,Price,Currency\nM-MUG,\"Product MUG\",550,INR\nPEN,\"Product PEN\",13.75,INR\n", $this->get($url.'/file')->assertOk()->streamedContent());

        $filled = $this->post($url.'/sheet', ['file' => UploadedFile::fake()->createWithContent('sheet.csv', "SKU,Stock,Selling Price\nM-MUG,4,1\nfree,4,77\npen,1,2\n")])->assertOk()->streamedContent();
        $this->assertSame("SKU,Stock,\"Selling Price\"\nM-MUG,4,550\nfree,4,77\npen,1,13.75\n", $filled);
        $path = XlsxWriter::write('Prices', ['SKU', 'Price'], [['PEN', 2], ['M-MUG', 1]]);
        $excel = $this->post($url.'/sheet', ['file' => new UploadedFile($path, 'sheet.xlsx', null, null, true)])->assertOk()->streamedContent();
        file_put_contents($path, $excel);
        $rows = iterator_to_array((new XlsxFile($path))->rows(array_key_first((new XlsxFile($path))->sheets())));
        $this->assertSame(['13.75', '550'], array_values(array_map(fn ($row) => $row[1], array_slice($rows, 1))));
        @unlink($path);
        $this->post($url.'/sheet', ['file' => UploadedFile::fake()->createWithContent('sheet.csv', "SKU,Stock\nMUG,4\n")])->assertSessionHasErrors(['file' => 'We need columns for SKU, price and could not find them all in this file. Check the column names in its first rows.']);
        $this->post($url.'/start', ['seen' => 'x'])->assertNotFound();
    }

    public function test_only_people_of_the_stock_and_only_while_it_is_on(): void
    {
        $channel = $this->channel('amazon', ['listings_read_at' => now()]);
        $mug = $this->sold($channel, 'MUG', 50000, 48000);
        $stranger = $this->user('Ben', 'ben@example.test');
        $this->workspaceFor($stranger, 'Ben');
        $this->actingAs($stranger);
        foreach ([['get', ''], ['put', '/rule'], ['post', '/start'], ['post', '/stop'], ['post', '/take'], ['post', '/agree'], ['post', '/listings/'.$mug->id], ['get', '/file']] as [$how, $to]) {
            $this->{$how}('/inventory/prices/'.$channel->id.$to)->assertStatus(404);
        }
        $this->post('/inventory/prices/products/'.$mug->item_id, ['price' => 1])->assertStatus(404);
        $this->get('/inventory/prices')->assertOk()->assertDontSee('Product MUG');
        $this->actingAs($this->owner);
        $other = $this->channel('flipkart');
        $this->post('/inventory/prices/'.$other->id.'/listings/'.$mug->id, ['do' => 'keep'])->assertNotFound();

        $this->switches(['inventory.prices']);
        $this->get('/inventory/prices/'.$channel->id)->assertStatus(404);
        $this->get('/inventory')->assertOk()->assertDontSee('/inventory/prices');
        $this->get('/inventory/products/'.$mug->item_id)->assertOk()->assertDontSee('Price changes')->assertSee('For your own use. It changes no price in your stores.');
        $this->get('/inventory/channels/'.$channel->id)->assertOk()->assertDontSee('/inventory/prices');
    }
}

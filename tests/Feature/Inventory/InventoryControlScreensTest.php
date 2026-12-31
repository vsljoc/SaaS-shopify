<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Http\Middleware\CheckBeforeSaving;
use App\Models\Inventory\Item;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order;
use App\Models\Inventory\Place;
use App\Models\Inventory\Purchase;
use App\Models\Inventory\Supplier;
use App\Services\Attention;
use App\Services\Inventory\Bundles;
use App\Services\Inventory\Days;
use App\Services\Inventory\LowStock;
use App\Services\Inventory\Places;
use App\Support\XlsxFile;
use App\Support\XlsxWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** The screens of phase 6: places, bundles, purchase orders, Excel files and the low-stock email. */
final class InventoryControlScreensTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->owner);
    }

    /** What the browser asks before it saves. */
    private function ask(string $method, string $url, array $data, string $fields)
    {
        return $this->call($method, $url, $data, [], [], ['HTTP_PRECOGNITION' => 'true', 'HTTP_PRECOGNITION_VALIDATE_ONLY' => $fields, 'HTTP_ACCEPT' => 'application/json']);
    }

    /** @return array<string, list<array<int, string>>> */
    private function excel(string $bytes): array
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'x'), $bytes);
        try {
            $file = new XlsxFile($path);

            return array_values(iterator_to_array($file->rows(array_key_first($file->sheets()))));
        } finally {
            unset($file);
            unlink($path);
        }
    }

    private function upload(string $name, array $head, array $rows): UploadedFile
    {
        $path = XlsxWriter::write('Stock', $head, $rows);
        try {
            return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    // ---- Places -------------------------------------------------------------------------------

    public function test_the_whole_way_with_places(): void
    {
        $mug = $this->item('MUG', 10);
        $this->item('CUP', 4);
        $amazon = $this->channel('amazon');
        $this->get('/inventory')->assertOk()->assertSee('name="pieces"', false);
        $this->get('/inventory/places')->assertOk()->assertSee('All your stock is in one place')->assertSee('at now?');
        $this->ask('POST', '/inventory/places', ['name' => 'Shop', 'main' => 'shop '], 'name,main')->assertUnprocessable();
        $this->post('/inventory/places', ['name' => 'Warehouse'])->assertSessionHasErrors('main');
        $this->post('/inventory/places', ['main' => 'Shop', 'name' => 'Warehouse', 'note' => 'Key at Ravi'])->assertRedirect()->assertSessionHasNoErrors();
        [$shop, $store] = [Place::query()->where('is_main', true)->sole(), Place::query()->where('is_main', false)->sole()];
        $this->post('/inventory/places', ['name' => 'shop'])->assertSessionHasErrors('name');
        $this->get('/inventory/places')->assertOk()->assertSee('Key at Ravi')->assertSee('Main place')->assertSee('Move stock')->assertDontSee('at now?');

        // Several products at once: all or none.
        $move = ['from' => $shop->id, 'to' => $store->id, 'lines' => [['sku' => 'mug', 'pieces' => 6], ['sku' => 'CUP', 'pieces' => 9], ['sku' => '', 'pieces' => '']]];
        $this->post('/inventory/places/move', $move)->assertSessionHasErrors('lines.1.pieces');
        $this->assertSame([10, 0], array_values($this->book->stockAt($mug)));
        $this->post('/inventory/places/move', ['to' => $shop->id] + $move)->assertSessionHasErrors('to');
        $this->post('/inventory/places/move', ['lines' => [['sku' => 'NOPE', 'pieces' => 1]]] + $move)->assertSessionHasErrors('lines.0.sku');
        $this->post('/inventory/places/move', ['lines' => [['sku' => '', 'pieces' => '']]] + $move)->assertSessionHasErrors('lines');
        $this->post('/inventory/places/move', ['lines' => [['sku' => 'MUG', 'pieces' => 6], ['sku' => 'CUP', 'pieces' => 4]]] + $move)->assertSessionHasNoErrors();
        $this->assertStringContainsString('10 pieces moved from Shop to Warehouse', session('status'));

        $this->get('/inventory/places/'.$store->id)->assertOk()->assertSee('10 pieces of 2 products')->assertSee('Product MUG')->assertDontSee('Remove this place');
        $this->get('/inventory/places/'.$store->id.'?q=cup')->assertOk()->assertSee('Product CUP')->assertDontSee('Product MUG');
        // In the list, a product at two places cannot be counted in one go.
        $this->get('/inventory')->assertOk()->assertSee('See where they are');
        $page = $this->get('/inventory/products/'.$mug->id)->assertOk()->assertSee('Where they are')->assertSee('Move to another place')->assertSee('known['.$store->id.']', false);
        $this->assertStringNotContainsString('name="was"', $page->getContent());

        $url = '/inventory/products/'.$mug->id;
        $this->post($url.'/stock', ['reason' => 'count', 'pieces' => 5])->assertSessionHasErrors('place');
        $this->post($url.'/stock', ['reason' => 'damaged', 'pieces' => 5, 'place' => $shop->id])->assertSessionHasErrors('pieces');
        $this->post($url.'/stock', ['reason' => 'count', 'pieces' => 5, 'place' => $store->id, 'known' => [$store->id => 6]])->assertSessionHasNoErrors();
        $this->assertSame([4, 5], array_values($this->book->stockAt($mug->refresh())));
        $this->post($url.'/place', ['from' => $store->id, 'to' => $shop->id, 'pieces' => 6])->assertSessionHasErrors('pieces');
        $this->post($url.'/place', ['from' => $store->id, 'to' => $shop->id, 'pieces' => 2, 'note' => 'For the fair'])->assertSessionHasNoErrors();
        $this->assertSame([6, 3], array_values($this->book->stockAt($mug->refresh())));
        $this->get('/inventory/history?kind=moved')->assertOk()->assertSee('Warehouse → Shop')->assertSee('2 moved')->assertSee('For the fair');

        $this->get('/inventory/channels/'.$amazon->id)->assertOk()->assertSee('Ships from');
        $this->put('/inventory/channels/'.$amazon->id.'/place', ['place' => $store->id])->assertSessionHasNoErrors();
        $this->assertSame($store->id, $amazon->refresh()->place_id);
        $this->put('/inventory/channels/'.$amazon->id.'/place', ['place' => 999])->assertSessionHasErrors('place');
        $this->post('/inventory/places/'.$store->id.'/main')->assertSessionHasNoErrors();
        $this->assertTrue($store->refresh()->is_main);
        $this->delete('/inventory/places/'.$shop->id)->assertSessionHasErrors('place');
        $this->put('/inventory/places/'.$shop->id, ['name' => 'Old shop'])->assertSessionHasNoErrors();
        // A new product can start at any of them.
        $this->post('/inventory', ['name' => 'Vase', 'sku' => 'VASE', 'on_hand' => 3, 'place' => $shop->id])->assertSessionHasNoErrors();
        $this->assertSame([0, 3], array_values($this->book->stockAt($this->book->bySku($this->workspace->id, 'VASE'))));

        // Off: one number everywhere, and it can still be counted.
        $this->switches(['inventory.places']);
        $this->get('/inventory/places')->assertNotFound();
        $this->get($url)->assertOk()->assertDontSee('Where they are')->assertSee('name="was"', false);
        $this->get('/inventory')->assertOk()->assertDontSee('See where they are');
        $this->post($url.'/stock', ['reason' => 'count', 'pieces' => 7, 'was' => 9])->assertSessionHasNoErrors();
        $this->assertSame(7, $mug->refresh()->on_hand);
        $this->assertHistoryAddsUp();
    }

    // ---- Bundles ------------------------------------------------------------------------------

    public function test_the_whole_way_with_bundles(): void
    {
        $mug = $this->item('MUG', 10, ['name' => 'Blue mug', 'cost_minor' => 5000]);
        $tea = $this->item('TEA', 4, ['name' => 'Green tea']);
        $this->get('/inventory')->assertOk()->assertSee('Make a bundle');
        $this->get('/inventory/bundles/new')->assertOk()->assertSee('What is in it')->assertSee('value="MUG"', false);
        $good = ['name' => 'Tea for two', 'sku' => 'SET', 'price' => '499.50', 'lines' => [['sku' => 'MUG', 'pieces' => 2], ['sku' => 'TEA', 'pieces' => 1]]];
        $fields = 'name,sku,price,lines,lines.*,lines.*.sku,lines.*.pieces';
        $this->ask('POST', '/inventory/bundles', $good, $fields)->assertNoContent();
        $this->assertSame(2, Item::query()->count(), 'Asking saves nothing.');
        $this->ask('POST', '/inventory/bundles', ['lines' => [['sku' => 'MUG', 'pieces' => 1]]] + $good, $fields)->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->post('/inventory/bundles', ['sku' => 'mug'] + $good)->assertSessionHasErrors('sku');
        $this->post('/inventory/bundles', ['lines' => [['sku' => 'MUG', 'pieces' => 2], ['sku' => 'mug', 'pieces' => 1]]] + $good)->assertSessionHasErrors('lines.0.sku');
        $this->post('/inventory/bundles', ['lines' => [['sku' => 'MUG', 'pieces' => '']]] + $good)->assertSessionHasErrors('lines.0.pieces');
        $this->post('/inventory/bundles', $good)->assertSessionHasNoErrors();
        $set = Item::query()->where('is_bundle', true)->sole();
        $this->assertSame([49950, 4], [$set->price_minor, $set->available()]);

        $url = '/inventory/products/'.$set->id;
        $this->get($url)->assertOk()->assertSee('Blue mug')->assertSee('Change what is in it')->assertSee('Enough for')->assertDontSee('id="change-stock"', false)->assertDontSee('Pieces kept back');
        $this->get('/inventory')->assertOk()->assertSee('Made of')->assertSee('Bundles');
        $this->get('/inventory?show=bundles')->assertOk()->assertSee('Tea for two')->assertDontSee('/products/'.$mug->id.'/stock');
        $this->get('/inventory/products/'.$mug->id)->assertOk()->assertSee('Part of these bundles')->assertSee('So is the bundle Tea for two.');
        $this->post($url.'/stock', ['reason' => 'received', 'pieces' => 5])->assertNotFound();
        $this->post($url.'/cost', ['cost' => 5])->assertNotFound();
        $this->put($url, ['name' => 'Tea for 2', 'sku' => 'SET', 'buffer' => 3, 'cost' => 9])->assertSessionHasNoErrors();
        $this->assertSame([0, null, 'Tea for 2'], [$set->refresh()->buffer, $set->cost_minor, $set->name]);

        $this->get('/inventory/bundles/'.$set->id)->assertOk()->assertSee('value="2"', false);
        $this->put('/inventory/bundles/'.$set->id, ['lines' => [['sku' => 'SET', 'pieces' => 2]]])->assertSessionHasErrors('lines.0.sku');
        $this->put('/inventory/bundles/'.$set->id, ['lines' => [['sku' => 'TEA', 'pieces' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(2, Item::query()->findOrFail($set->id)->available());
        // An ordinary product is asked first, and its number goes.
        $this->get('/inventory/bundles/'.$mug->id)->assertOk()->assertSee('You have 10 of it counted');
        $this->put('/inventory/bundles/'.$mug->id, ['lines' => [['sku' => 'TEA', 'pieces' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame([true, 0], [$mug->refresh()->is_bundle, $mug->on_hand]);
        $this->delete('/inventory/bundles/'.$mug->id)->assertSessionHasNoErrors();
        $this->delete('/inventory/bundles/'.$mug->id)->assertNotFound();

        // Off: those that exist go on selling.
        $this->switches(['inventory.bundles']);
        $this->get('/inventory/bundles/new')->assertNotFound();
        $this->get($url)->assertOk()->assertSee('What is in it')->assertDontSee('Change what is in it')->assertDontSee('Make it an ordinary product');
        $this->get('/inventory')->assertOk()->assertDontSee('Make a bundle');
        $this->assertSame(2, Item::query()->findOrFail($set->id)->available());
        $this->assertHistoryAddsUp();
    }

    // ---- Purchase orders ----------------------------------------------------------------------

    public function test_the_whole_way_with_a_purchase_order(): void
    {
        $this->get('/inventory/purchases')->assertOk()->assertSee('No products to order yet');
        $mug = $this->item('MUG', 0, ['cost_minor' => 5000]);
        $this->item('CUP', 1);
        $this->get('/inventory/purchases')->assertOk()->assertSee('No purchase orders yet');
        // From the reorder list, with the products ticked there.
        $this->get('/inventory/reorder?show=unknown')->assertOk();
        $this->get('/inventory/purchases/new?products[]='.$mug->id)->assertOk()->assertSee('value="MUG"', false)->assertSee('value="50"', false)->assertSee('Name of the supplier');

        $day = Days::today()->addDays(4)->format('Y-m-d');
        $form = ['supplier_name' => 'Jaipur Pottery', 'supplier_email' => 'sales@jaipur.example', 'lines' => [['sku' => 'MUG', 'pieces' => 20, 'cost' => '61.50'], ['sku' => 'CUP', 'pieces' => 5, 'cost' => '']], 'expected_on' => $day, 'note' => 'Blue glaze', 'do' => 'draft'];
        $this->ask('POST', '/inventory/purchases', $form, 'supplier_name,supplier_email,lines,lines.*,lines.*.sku,lines.*.pieces,lines.*.cost,expected_on,do')->assertNoContent();
        $this->assertSame([0, 0], [Supplier::query()->count(), Purchase::query()->count()], 'Asking saves nothing.');
        foreach (['supplier_name' => ['supplier_name' => ''], 'expected_on' => ['expected_on' => '2020-01-01'], 'lines.0.pieces' => ['lines' => [['sku' => 'MUG', 'pieces' => 0]]], 'lines' => ['lines' => [['sku' => '']]]] as $field => $wrong) {
            $this->post('/inventory/purchases', $wrong + $form)->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Supplier::query()->count());
        $this->post('/inventory/purchases', $form)->assertSessionHasNoErrors();
        $p = Purchase::query()->sole();
        $url = '/inventory/purchases/'.$p->id;
        $this->get($url)->assertOk()->assertSee('PO-0001')->assertSee('Send it to Jaipur Pottery')->assertSee('mailto:sales%40jaipur.example', false)->assertSee('1,230')->assertSee('Mark as ordered')->assertDontSee('id="arrived"', false);
        $rows = $this->excel($this->get($url.'/file?as=xlsx')->assertOk()->streamedContent());
        $this->assertSame([['SKU', 'Product', 'Pieces', 'Price of one', 'Total', 'Currency'], ['MUG', 'Product MUG', '20', '61.5', '1230', 'INR'], [0 => 'CUP', 1 => 'Product CUP', 2 => '5', 5 => 'INR']], $rows);

        // The supplier is known now.
        $this->post('/inventory/purchases', ['supplier' => 'new'] + $form)->assertSessionHasErrors('supplier_name');
        $this->get($url.'/edit')->assertOk()->assertSee('value="61.50"', false)->assertSee('Blue glaze');
        $this->put($url, ['supplier' => $p->supplier_id, 'lines' => [['sku' => 'MUG', 'pieces' => 10, 'cost' => 60]], 'expected_on' => $day])->assertSessionHasNoErrors();
        $this->assertSame([10], $p->refresh()->lines->pluck('pieces')->all());
        $this->post($url.'/receive', ['arrived' => [$p->lines[0]->id => 1]])->assertSessionHasErrors('purchase');
        $this->post($url.'/order', ['expected_on' => $day])->assertSessionHasNoErrors();

        $line = $p->refresh()->lines[0]->id;
        $this->get($url)->assertOk()->assertSee('id="arrived"', false)->assertSee('arrived['.$line.']', false)->assertSee('Cancel this order');
        $this->post($url.'/receive', ['arrived' => [$line => 0], 'known' => [$line => 0]])->assertSessionHasErrors('arrived');
        $this->post($url.'/receive', ['arrived' => [$line => 4], 'known' => [$line => 0], 'costs' => 1])->assertSessionHasNoErrors();
        $this->assertSame([4, 6000], [$mug->refresh()->on_hand, $mug->cost_minor]);
        $this->post($url.'/receive', ['arrived' => [$line => 4], 'known' => [$line => 0]])->assertSessionHasErrors('arrived.'.$line);
        $this->get($url)->assertOk()->assertSee('6 to come')->assertSee('The rest will not come');
        $this->get('/inventory/products/'.$mug->id)->assertOk()->assertSee('PO-0001');
        $this->get('/inventory/purchases')->assertOk()->assertSee('Some arrived')->assertSee('4 arrived');

        // Late: said on Home and on the order.
        $this->travel(6)->days();
        $said = collect(app(Attention::class)->for($this->owner, collect(), true)['items'])->pluck('text')->implode('|');
        $this->assertStringContainsString('Purchase order PO-0001 should have arrived', $said);
        $this->get($url)->assertOk()->assertSee('It should have arrived on');
        $this->post($url.'/close')->assertSessionHasNoErrors();
        $this->assertSame(Purchase::DONE, $p->refresh()->status);
        $this->get('/inventory/purchases?show=done')->assertOk()->assertSee('Closed, some never came');
        $this->get($url.'/edit')->assertNotFound();
        $this->put('/inventory/suppliers/'.$p->supplier_id, ['name' => 'Jaipur Blue', 'email' => 'nope'])->assertSessionHasErrors('email');
        $this->put('/inventory/suppliers/'.$p->supplier_id, ['name' => 'Jaipur Blue'])->assertSessionHasNoErrors();
        $this->delete('/inventory/suppliers/'.$p->supplier_id)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Jaipur Blue');
        $this->assertHistoryAddsUp();
    }

    // ---- Excel --------------------------------------------------------------------------------

    public function test_an_excel_stock_sheet_comes_back_filled_in(): void
    {
        $this->item('MUG', 10, ['buffer' => 1]);
        $channel = $this->channel('meesho', ['credentials' => null]);
        $url = '/inventory/channels/'.$channel->id;
        $answer = $this->post($url.'/stock-sheet', ['file' => $this->upload('stock.xlsx', ['Product Name', 'SKU ID', 'Your Stock Count', 'Price'], [['Mug', 'mug', 2, 300], ['Vase', 'VASE', 7, 100]])])->assertOk();
        $this->assertStringEndsWith('.xlsx', $answer->headers->get('content-disposition'));
        $this->assertSame([['Product Name', 'SKU ID', 'Your Stock Count', 'Price'], ['Mug', 'mug', '9', '300'], ['Vase', 'VASE', '7', '100']], $this->excel($answer->streamedContent()));
        $this->assertStringContainsString('1 row filled in. Not in your stock: VASE.', session('status'));
        foreach ([['stock.xls', "\xD0\xCF\x11\xE0old", 'old Excel'], ['stock.xlsx', "PK\x03\x04broken", 'Excel']] as [$name, $bytes, $words]) {
            $this->post($url.'/stock-sheet', ['file' => UploadedFile::fake()->createWithContent($name, $bytes)])->assertSessionHasErrors('file');
            $this->assertStringContainsString($words, session('errors')->first('file'));
        }
        $this->post($url.'/stock-sheet', ['file' => $this->upload('stock.xlsx', ['A', 'B'], [['x', 1]])])->assertSessionHasErrors('file');

        $orders = $this->upload('orders.xlsx', ['Sub Order No', 'SKU', 'Quantity', 'Order Date'], [['S1', 'MUG', 3, '2027-01-04'], ['S2', 'MUG', 1, '2027-01-04']]);
        $this->post($url.'/order-file', ['file' => $orders])->assertSessionHasNoErrors();
        $this->assertSame(2, Order::query()->count());
        $this->post($url.'/order-file', ['file' => $orders])->assertSessionHasNoErrors();
        $this->assertSame([2, 6], [Order::query()->count(), Item::query()->sole()->on_hand]);
        $this->assertSame([['SKU', 'Product', 'Stock'], ['MUG', 'Product MUG', '5']], $this->excel($this->get($url.'/stock-file?as=xlsx')->assertOk()->streamedContent()));
    }

    public function test_lists_can_be_had_for_excel(): void
    {
        $this->item('=1+1', 5, ['name' => '@mug', 'cost_minor' => 12050]);
        $history = $this->get('/inventory/history/export?as=xlsx')->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $history->headers->get('content-type'));
        $rows = $this->excel($history->streamedContent());
        $this->assertSame(['=1+1', '@mug', '5', '120.5'], [$rows[1][2], $rows[1][3], $rows[1][5], $rows[1][10]]);
        $this->assertStringContainsString("'=1+1,'@mug", $this->get('/inventory/history/export')->assertOk()->streamedContent());
        $this->assertSame('SKU', $this->excel($this->get('/inventory/analytics/export?as=xlsx')->assertOk()->streamedContent())[0][0]);
        $this->assertSame('SKU', $this->excel($this->get('/inventory/reorder/export?as=xlsx&show=unknown')->assertOk()->streamedContent())[0][0]);
        $this->get('/inventory/history/export?as=pdf')->assertSessionHasErrors('as');
    }

    // ---- Low-stock email, rights and switches -------------------------------------------------

    public function test_the_email_is_switched_on_from_the_stock_page(): void
    {
        $this->get('/inventory')->assertOk()->assertSee('id="low-mail"', false)->assertDontSee('Low-stock email: on');
        $this->item('MUG', 1);
        $this->put('/inventory/low-stock-email', ['on' => 1])->assertSessionHasErrors('to');
        $this->put('/inventory/low-stock-email', ['on' => 1, 'to' => [$this->user('X', 'x@example.test')->id]])->assertSessionHasErrors('to.0');
        $this->put('/inventory/low-stock-email', ['on' => 1, 'to' => [$this->owner->id]])->assertSessionHasNoErrors();
        $this->assertSame(['on' => true, 'to' => [$this->owner->id]], app(LowStock::class)->settings($this->workspace->id));
        $this->get('/inventory')->assertOk()->assertSee('Low-stock email: on');
        $this->put('/inventory/low-stock-email', ['on' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(app(LowStock::class)->settings($this->workspace->id)['on']);
        $this->artisan('inventory:low-stock')->expectsOutput('Emails sent: 0')->assertSuccessful();
        $this->switches(['inventory.alerts']);
        $this->get('/inventory')->assertOk()->assertDontSee('id="low-mail"', false);
        $this->put('/inventory/low-stock-email', ['on' => 0])->assertNotFound();
    }

    public function test_nobody_else_gets_near_it(): void
    {
        $mug = $this->item('MUG', 10);
        $store = app(Places::class)->add($this->workspace->id, 'Warehouse', null, 'Shop');
        $set = app(Bundles::class)->make($this->workspace->id, ['sku' => 'SET', 'name' => 'Set'], [$mug->id => 2]);
        $supplier = Supplier::create(['workspace_id' => $this->workspace->id, 'name' => 'S']);
        $purchase = Purchase::create(['workspace_id' => $this->workspace->id, 'supplier_id' => $supplier->id, 'seq' => 1]);
        $stranger = $this->user('Zoya', 'zoya@example.test');
        $this->workspaceFor($stranger, 'Zoya Foods');
        $editor = $this->user('Mira', 'mira@example.test');
        $this->member($editor, $this->workspace->id, 'editor');
        foreach ([$stranger, $editor] as $user) {
            $this->actingAs($user);
            foreach ([['GET', '/places/'.$store->id], ['PUT', '/places/'.$store->id], ['POST', '/places/'.$store->id.'/main'], ['DELETE', '/places/'.$store->id], ['GET', '/bundles/'.$set->id], ['PUT', '/bundles/'.$set->id], ['DELETE', '/bundles/'.$set->id],
                ['GET', '/purchases/'.$purchase->id], ['GET', '/purchases/'.$purchase->id.'/edit'], ['GET', '/purchases/'.$purchase->id.'/file'], ['PUT', '/purchases/'.$purchase->id], ['POST', '/purchases/'.$purchase->id.'/order'], ['POST', '/purchases/'.$purchase->id.'/receive'],
                ['POST', '/purchases/'.$purchase->id.'/close'], ['DELETE', '/purchases/'.$purchase->id], ['PUT', '/suppliers/'.$supplier->id], ['DELETE', '/suppliers/'.$supplier->id], ['POST', '/products/'.$mug->id.'/place']] as [$method, $path]) {
                $status = $this->call($method, '/inventory'.$path)->getStatusCode();
                $this->assertContains($status, [403, 404], $user->name.' '.$method.' '.$path.': '.$status);
            }
        }
        $this->assertSame([10, 1, 1], [$mug->refresh()->on_hand, Purchase::query()->count(), Supplier::query()->whereNull('archived_at')->count()]);
        // Another business of the same person: its suppliers and products are not offered here.
        $this->actingAs($this->owner);
        $other = $this->workspaceFor($this->owner, 'Second');
        $this->book->create($other->id, ['sku' => 'OTHER', 'name' => 'Other'], 5);
        $this->post('/inventory/purchases?workspace='.$other->id, ['supplier' => $supplier->id, 'supplier_name' => '', 'lines' => [['sku' => 'OTHER', 'pieces' => 1]], 'expected_on' => Days::today()->format('Y-m-d')])->assertSessionHasErrors('supplier');
        $this->get('/inventory/purchases/new?workspace='.$other->id.'&products[]='.$mug->id)->assertOk()->assertDontSee('value="MUG"', false);
    }

    public function test_every_option_can_be_switched_off_alone(): void
    {
        $mug = $this->item('MUG', 10);
        app(Places::class)->add($this->workspace->id, 'Warehouse', null, 'Shop');
        app(Bundles::class)->make($this->workspace->id, ['sku' => 'SET', 'name' => 'Set'], [$mug->id => 2]);
        $this->channel('amazon');
        foreach (['inventory.purchases' => '/inventory/purchases', 'inventory.bundles' => '/inventory/bundles/new', 'inventory.places' => '/inventory/places', 'inventory.alerts' => null, 'inventory.analytics' => '/inventory/reorder'] as $option => $gone) {
            $this->switches([$option]);
            foreach (['/inventory', '/inventory/products/'.$mug->id, '/inventory/history', '/inventory/orders', '/inventory/channels', '/inventory/purchases', '/inventory/purchases/new', '/inventory/places', '/inventory/reorder', '/inventory/analytics'] as $page) {
                $answer = $this->get($page);
                if ($gone !== null && str_starts_with($page, $gone) || ($option === 'inventory.analytics' && $page === '/inventory/analytics')) {
                    $answer->assertNotFound();
                } else {
                    $answer->assertOk();
                    $gone === null ?: $this->assertStringNotContainsString('href="'.url($gone), $answer->getContent(), $option.' off, but '.$page.' leads there');
                }
            }
        }
    }

    public function test_forms_are_checked_before_saving_only_where_nothing_is_written_first(): void
    {
        foreach (CheckBeforeSaving::INLINE as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
        $before = [Movement::query()->count(), DB::table('inv_places')->count(), DB::table('inv_purchases')->count(), DB::table('inv_settings')->count()];
        $mug = $this->item('MUG', 3);
        $this->ask('PUT', '/inventory/low-stock-email', ['on' => 1, 'to' => [$this->owner->id]], 'on,to,to.*')->assertNoContent();
        $this->ask('POST', '/inventory/places', ['main' => 'A', 'name' => 'B'], 'main,name')->assertNoContent();
        $this->ask('PUT', '/inventory/bundles/'.$mug->id, ['lines' => [['sku' => 'MUG', 'pieces' => 2]]], 'lines,lines.*,lines.*.sku,lines.*.pieces')->assertNoContent();
        $this->assertSame([$before[0] + 1, $before[1], $before[2], $before[3]], [Movement::query()->count(), DB::table('inv_places')->count(), DB::table('inv_purchases')->count(), DB::table('inv_settings')->count()]);
    }
}

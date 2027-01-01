<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\CartReminder;
use App\Models\Tenant\SiteCategory;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Cart;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SiteProductVariant;
use App\Models\Tenant\WishlistItem;
use App\Services\StoreCustomers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** Customers, saved products, left carts and products from a file. */
final class StoreCustomersTest extends TestCase
{
    use MakesStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
    }

    private function import(Tenant $store, string $csv, string $do = 'import'): array
    {
        $this->post($this->tool($store, '/products-import'), ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv), 'do' => $do])->assertSessionHasNoErrors();

        return session('import');
    }

    public function test_customers_are_listed_and_can_save_products(): void
    {
        $store = $this->site('varnam-people');
        $lamp = $this->product($store, 'Brass lamp', 99900);
        // Saved before signing in: it is kept and saved afterwards.
        $this->get($this->host($store).'/products/brass-lamp')->assertOk()->assertSee('Save for later');
        $this->in($store, fn () => Customer::create(['name' => '=Priya', 'email' => 'priya@example.com', 'password' => 'correct-horse-9', 'phone' => '9820144617']));
        $this->post($this->host($store).'/account/saved', ['product_id' => $lamp->id])->assertRedirect($this->host($store).'/account/login');
        $this->post($this->host($store).'/account/login', ['email' => 'priya@example.com', 'password' => 'correct-horse-9'])->assertRedirect($this->host($store).'/account/saved');
        $this->get($this->host($store).'/account/saved')->assertOk()->assertSee('Brass lamp');
        $this->post($this->host($store).'/account/saved', ['product_id' => $lamp->id])->assertRedirect();
        $this->assertSame(1, $this->in($store, fn () => WishlistItem::query()->count()));
        $this->post($this->host($store).'/account/saved', ['product_id' => 9999])->assertNotFound();

        $this->post($this->host($store).'/cart/add', ['product_id' => $lamp->id, 'quantity' => 2]);
        $this->post($this->host($store).'/checkout', $this->address())->assertSessionHasNoErrors();
        $id = $this->in($store, fn () => Customer::query()->sole()->id);
        $this->get($this->tool($store, '/customers'))->assertOk()->assertSee('=Priya')->assertSee('9820144617');
        $this->get($this->tool($store, '/customers?q=100%25'))->assertOk()->assertSee('Nobody found');
        $this->get($this->tool($store, '/customers/'.$id))->assertOk()->assertSee('Brass lamp')->assertSee('ORD-');
        $csv = $this->get($this->tool($store, '/customers/export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Priya", $csv);
        $this->assertStringContainsString('priya@example.com', $csv);

        $this->shopper($store, 'priya@example.com');
        $this->delete($this->host($store).'/account/saved/'.$lamp->id)->assertRedirect();
        $this->assertSame(0, $this->in($store, fn () => WishlistItem::query()->count()));
        $this->actingAs($this->person())->get('http://127.0.0.1/sites/'.$store->id.'/customers')->assertForbidden();
    }

    public function test_a_left_cart_is_reminded_once_and_only_who_wants_emails(): void
    {
        $store = $this->site('varnam-carts');
        $lamp = $this->product($store, 'Brass lamp', 99900);
        foreach (['yes@example.com' => true, 'no@example.com' => false] as $email => $wants) {
            $this->shopper($store, $email, ['marketing_opt_in' => $wants]);
            $this->post($this->host($store).'/cart/add', ['product_id' => $lamp->id, 'quantity' => 1])->assertSessionHasNoErrors();
        }
        $url = $this->tool($store, '/carts');
        $this->get($url)->assertOk()->assertSee('No left carts');
        $this->put($url.'/reminders', ['on' => '1', 'hours' => '4', 'coupon' => 'NOPE'])->assertSessionHasErrors('coupon');
        $life = app(StoreCustomers::class);
        Carbon::setTestNow(now()->addHours(5));
        $this->assertSame(0, $life->remindDue($store), 'off until the owner switches it on');
        $this->actingAs($this->owner);
        $this->put($url.'/reminders', ['on' => '1', 'hours' => '4'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('yes@example.com')->assertSee('Wants no emails');
        $this->assertSame(1, $life->remindDue($store));
        $this->assertSame(0, $life->remindDue($store));
        Mail::assertSent(CartReminder::class, 1);
        Mail::assertSent(CartReminder::class, fn (CartReminder $m) => $m->hasTo('yes@example.com') && str_contains($m->render(), 'Brass lamp') && str_contains($m->cartUrl, 'varnam-carts'));
        $no = $this->in($store, fn () => Cart::query()->whereRelation('customer', 'email', 'no@example.com')->value('id'));
        $this->post($url.'/'.$no.'/remind')->assertSessionHasErrors('cart');
    }

    public function test_products_come_from_our_file_and_from_shopifys(): void
    {
        $store = $this->site('varnam-import');
        $this->in($store, fn () => SiteCategory::create(['name' => 'Home', 'slug' => 'home']));
        $sample = $this->get($this->tool($store, '/products-import/sample'))->assertOk()->streamedContent();
        $this->assertSame([2, 0, []], [($r = $this->import($store, $sample, 'check'))['added'], $r['updated'], $r['problems']]);
        $before = $this->in($store, fn () => SiteProduct::query()->where('sample', false)->count());
        $this->assertSame(0, $before);
        $this->assertSame(2, $this->import($store, $sample)['added']);
        $shirt = $this->in($store, fn () => SiteProduct::query()->where('slug', 'linen-shirt')->with(['options', 'variants'])->sole());
        $this->assertSame(['draft', 13, ['S', 'M']], [$shirt->status, $shirt->stock_quantity, array_column($shirt->options[0]->values, 'label')]);
        $this->assertSame(500, $this->in($store, fn () => SiteProduct::query()->where('slug', 'cotton-table-runner')->value('tax_rate')));

        $this->in($store, function (): void {
            $db = \Illuminate\Support\Facades\DB::connection('tenant');
            $media = $db->table('site_media')->insertGetId(['path' => 'sites/x/a.webp', 'width' => 10, 'height' => 10, 'mime' => 'image/webp', 'created_at' => now(), 'updated_at' => now()]);
            $db->table('site_product_images')->insert(['product_id' => SiteProduct::query()->where('slug', 'cotton-table-runner')->value('id'), 'media_id' => $media, 'alt' => '', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        });
        // The same SKU again changes only what the file says.
        $again = $this->import($store, "Name,Price,SKU,Stock\n,\"1,500.50\",run-01,3\n");
        $this->assertSame([0, 1, []], [$again['added'], $again['updated'], $again['problems']]);
        $runner = $this->in($store, fn () => SiteProduct::query()->where('slug', 'cotton-table-runner')->sole());
        $this->assertSame(['Cotton table runner', 150050, 165000, 3, 500, ['handwoven', 'cotton']], [$runner->name, $runner->price_minor, $runner->compare_at_minor, $runner->stock_quantity, (int) $runner->tax_rate, $runner->tags]);
        $this->assertSame(1, $this->in($store, fn () => \Illuminate\Support\Facades\DB::connection('tenant')->table('site_product_images')->where('product_id', $runner->id)->count()), 'its picture stays');

        $shopify = "Handle,Title,Body (HTML),Tags,Published,Option1 Name,Option1 Value,Variant SKU,Variant Grams,Variant Inventory Qty,Variant Price,Variant Compare At Price,Image Src\n"
            ."mug,Clay mug,<p>Hand &amp; wheel.</p>,\"clay, mug\",true,Title,Default Title,MUG-1,400.0,7,650.00,800.00,https://x.test/a.jpg\n"
            ."mug,,,,,,,,,,,,https://x.test/b.jpg\n"
            ."bad,Bad price,x,,true,Title,Default Title,BAD-1,0,1,abc,,\n";
        $r = $this->import($store, $shopify);
        $this->assertSame([1, 'Bad price', 4], [$r['added'], $r['problems'][0]['name'], $r['problems'][0]['line']]);
        $mug = $this->in($store, fn () => SiteProduct::query()->where('slug', 'clay-mug')->sole());
        $this->assertSame(['published', 'Hand & wheel.', 65000, 7], [$mug->status, $mug->description, $mug->price_minor, $mug->stock_quantity]);
        $this->assertStringContainsString('no category', $this->import($store, "Name,Price,Category\nX,10,Garden\n")['problems'][0]['why']);
        $this->assertSame(1, $this->import($store, "Name;Price;Category\nVase;10;home\n")['added']);
        $this->post($this->tool($store, '/products-import'), ['file' => UploadedFile::fake()->createWithContent('p.csv', "a,b\n1,2"), 'do' => 'import'])->assertSessionHasErrors('file');
        $this->assertSame(1, $this->in($store, fn () => SiteProductVariant::query()->where('sku', 'MUG-1')->count()));
    }
}

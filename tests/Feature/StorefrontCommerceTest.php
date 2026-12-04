<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderItem;
use App\Models\Tenant\Review;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SiteProductImage;
use App\Models\Tenant\SiteProductOption;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\SitePageService;
use App\Support\Stock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Shopper flows on a published store: stock-checked cart per variant, guest sign-in to checkout
 * with the cart kept, variant rows locked at order time with product totals kept in step, order
 * lines that keep the variant bought, reviews from delivered orders, tracking, store 404.
 * Runs against a disposable PostgreSQL schema (set PROVISIONING_TEST_DATABASE).
 */
class StorefrontCommerceTest extends TestCase
{
    private array $schemas = [];
    private User $owner;
    private Tenant $store;
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $this->assertSame($database, DB::scalar('select current_database()'));
        $schema = 'storefront_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config()->set('session.driver', 'database');

        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001',
        ]);
        $this->store = $this->publishedStore('kora-test');
        $this->base = 'http://'.$this->store->platform_host;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->schemas) {
                tenancy()->end();
                foreach (array_reverse($this->schemas) as $schema) {
                    DB::statement('drop schema if exists '.$schema.' cascade');
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_cart_only_takes_published_products_within_stock(): void
    {
        $vase = $this->product('Sand bud vase', 145000, 3);
        $draft = $this->product('Private glaze test', 50000, 9, 'draft');
        $cups = $this->product('Stacking cups', 165000, 0);

        $this->get($this->base.'/products/sand-bud-vase')->assertOk()->assertSee('Only 3 left')->assertSee('₹1,450');
        $this->get($this->base.'/products/stacking-cups')->assertOk()->assertSee('Sold out');

        $this->post($this->base.'/cart/add', ['product_id' => $vase->id, 'quantity' => 2])
            ->assertRedirect($this->base.'/cart')->assertSessionHasNoErrors();
        $this->post($this->base.'/cart/add', ['product_id' => $vase->id, 'quantity' => 2])
            ->assertSessionHasErrors(['quantity' => 'Only 1 more can be added. You already have 2 in your cart.']);
        $this->post($this->base.'/cart/add', ['product_id' => $draft->id, 'quantity' => 1])
            ->assertSessionHasErrors(['product_id' => 'This piece is no longer available.']);
        $this->post($this->base.'/cart/add', ['product_id' => $cups->id, 'quantity' => 1])
            ->assertSessionHasErrors(['quantity' => 'This piece has sold out.']);

        // A product without options sells its Default variant.
        $item = $this->inTenant(fn () => CartItem::where('product_id', $vase->id)->sole());
        $this->assertSame(2, (int) $item->quantity);
        $this->assertSame($this->defaultVariantId($vase), $item->variant_id);

        $this->patch($this->base.'/cart/items/'.$item->id, ['quantity' => 4])->assertSessionHasErrors('items.'.$item->id);
        $this->patch($this->base.'/cart/items/'.$item->id, ['quantity' => 3])->assertSessionHasNoErrors();
        $this->get($this->base.'/cart')->assertOk()->assertSee('Sand bud vase')->assertSee('₹4,350')
            ->assertSee('Sign in to check out')->assertDontSee('Private glaze test')->assertDontSee('sfc-variant', false);
    }

    public function test_a_product_with_options_needs_one_of_its_own_switched_on_variants_and_lines_are_per_variant(): void
    {
        $indigo = $this->media('indigo');
        $rust = $this->media('rust');
        [$saree, $v] = $this->saree([
            'Indigo / S' => ['stock_quantity' => 2, 'media_id' => $indigo->id],
            'Indigo / M' => ['stock_quantity' => 0],
            'Rust / S' => ['stock_quantity' => 3, 'price_minor' => 210000],
            'Rust / M' => ['stock_quantity' => 4, 'is_active' => false],
        ], galleryMediaId: $rust->id);
        $vase = $this->product('Sand bud vase', 145000, 5, imagePath: 'products/sand-bud-vase.jpg');
        $vaseDefault = $this->defaultVariantId($vase);
        $this->assertSame(5, (int) $saree->stock_quantity, 'Inactive variants do not count towards the total.');
        $add = fn (array $data) => $this->post($this->base.'/cart/add', $data + ['product_id' => $saree->id, 'quantity' => 1]);

        $add([])->assertSessionHasErrors(['variant_id' => 'Choose a colour and size.']);
        $add(['variant_id' => ''])->assertSessionHasErrors(['variant_id' => 'Choose a colour and size.']);
        $add(['variant_id' => $vaseDefault])
            ->assertSessionHasErrors(['variant_id' => 'That choice is not available for this piece. Choose a colour and size.']);
        $this->post($this->base.'/cart/add', ['product_id' => $vase->id, 'variant_id' => $v['Indigo / S']->id])
            ->assertSessionHasErrors(['variant_id' => 'That choice is not available for this piece.']);
        $add(['variant_id' => $v['Rust / M']->id])
            ->assertSessionHasErrors(['variant_id' => 'Rust / M is no longer available. Choose another colour or size.']);
        $add(['variant_id' => $v['Indigo / M']->id])
            ->assertSessionHasErrors(['quantity' => 'Indigo / M has sold out. Choose another colour or size.']);
        $add(['variant_id' => 'indigo'])->assertSessionHasErrors('variant_id');
        $this->assertSame(0, $this->inTenant(fn () => CartItem::count()));

        $add(['variant_id' => $v['Indigo / S']->id, 'quantity' => 2])->assertRedirect($this->base.'/cart')->assertSessionHasNoErrors();
        $add(['variant_id' => $v['Indigo / S']->id])->assertSessionHasErrors(['quantity' => 'You already have all 2 in your cart.']);
        $add(['variant_id' => $v['Rust / S']->id])->assertSessionHasNoErrors();
        $this->post($this->base.'/cart/add', ['product_id' => $vase->id])->assertSessionHasNoErrors();
        $this->post($this->base.'/cart/add', ['product_id' => $vase->id, 'variant_id' => $vaseDefault])->assertSessionHasNoErrors();

        // One line per variant, priced from the variant's override or the product.
        $this->assertSame([
            [$v['Indigo / S']->id, 2, 185000],
            [$v['Rust / S']->id, 1, 210000],
            [$vaseDefault, 2, 145000],
        ], $this->cartLines());

        // Pictures: the variant's own, else the first gallery picture, else the legacy image.
        $this->get($this->base.'/cart')->assertOk()
            ->assertSeeInOrder(['Chanderi saree', 'Indigo / S', '₹1,850 each', 'Chanderi saree', 'Rust / S', '₹2,100 each', 'Sand bud vase', '₹1,450 each'])
            ->assertSee('storage/sites/test/indigo-400.jpg')->assertSee('storage/sites/test/rust-400.jpg')
            ->assertSee('storage/products/sand-bud-vase.jpg')->assertDontSee('indigo-200.jpg')
            ->assertSee('/products/chanderi-saree?variant='.$v['Indigo / S']->id, false)
            ->assertDontSee('sfc-variant">Default', false)
            ->assertSee('Only 2 left');

        // Signing in adds the guest's lines to the customer's own cart, variant by variant.
        $priya = $this->customer('Priya Nair', 'priya@example.test');
        $this->inTenant(function () use ($priya, $saree, $v): void {
            $cart = Cart::create(['customer_id' => $priya->id]);
            CartItem::create(['cart_id' => $cart->id, 'product_id' => $saree->id, 'variant_id' => $v['Indigo / S']->id, 'quantity' => 1, 'unit_price_minor' => 185000]);
        });
        $this->signIn('priya@example.test');
        $this->assertSame(1, $this->inTenant(fn () => Cart::count()));
        $this->assertSame([
            [$v['Indigo / S']->id, 3, 185000],
            [$v['Rust / S']->id, 1, 210000],
            [$vaseDefault, 2, 145000],
        ], $this->cartLines());

        // The merged line is over the variant's stock: the cart says so and checkout waits.
        $indigoLine = $this->inTenant(fn () => CartItem::where('variant_id', $v['Indigo / S']->id)->sole());
        $this->get($this->base.'/cart')->assertOk()->assertSee('Only 2 left. Lower the quantity to 2 to check out.');
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/cart');
        $this->patch($this->base.'/cart/items/'.$indigoLine->id, ['quantity' => 3])
            ->assertSessionHasErrors(['items.'.$indigoLine->id => 'Only 2 left. Choose 2 or fewer.']);
        $this->patch($this->base.'/cart/items/'.$indigoLine->id, ['quantity' => 2])->assertSessionHasNoErrors();
        $this->get($this->base.'/checkout')->assertOk()->assertSee('Indigo / S')->assertSee('Rust / S');

        // Switching a variant off stops its line from being bought.
        $this->inTenant(fn () => SiteProductVariant::whereKey($v['Rust / S']->id)->update(['is_active' => false]));
        $rustLine = $this->inTenant(fn () => CartItem::where('variant_id', $v['Rust / S']->id)->sole());
        $this->get($this->base.'/cart')->assertOk()->assertSee('No longer available. Remove it to check out.');
        $this->patch($this->base.'/cart/items/'.$rustLine->id, ['quantity' => 1])
            ->assertSessionHasErrors(['items.'.$rustLine->id => 'No longer available. Remove it to check out.']);
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/cart');
    }

    public function test_guest_signs_in_to_checkout_and_keeps_the_guest_cart(): void
    {
        $vase = $this->product('Sand bud vase', 145000, 5);
        $mug = $this->product('Ink mug', 89000, 10);
        $priya = $this->customer('Priya Nair', 'priya@example.test');
        $this->inTenant(function () use ($priya, $mug): void {
            $cart = Cart::create(['customer_id' => $priya->id]);
            CartItem::create(['cart_id' => $cart->id, 'product_id' => $mug->id, 'variant_id' => $this->defaultVariantIdInTenant($mug), 'quantity' => 1, 'unit_price_minor' => 89000]);
        });

        $this->post($this->base.'/cart/add', ['product_id' => $vase->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/account/login?redirect=%2Fcheckout');
        $this->get($this->base.'/account/login?redirect=%2Fcheckout')->assertOk()
            ->assertSee('name="redirect" value="/checkout"', false)->assertSee('Sign in to finish your order.');

        $this->post($this->base.'/account/login', [
            'email' => 'priya@example.test', 'password' => 'correct-horse-9', 'redirect' => '/checkout',
        ])->assertRedirect($this->base.'/checkout');

        $lines = $this->inTenant(fn () => Cart::where('customer_id', $priya->id)->sole()->items()->pluck('quantity', 'product_id')->all());
        $this->assertEquals([$mug->id => 1, $vase->id => 1], $lines);
        $this->assertSame(1, $this->inTenant(fn () => Cart::count()));

        $this->get($this->base.'/checkout')->assertOk()
            ->assertSee('value="Priya Nair"', false)->assertSee('Place order · ₹2,340')->assertSee('Test mode');

        $this->post($this->base.'/account/logout');
        $this->post($this->base.'/account/login', [
            'email' => 'priya@example.test', 'password' => 'correct-horse-9', 'redirect' => '//evil.example/steal',
        ])->assertRedirect($this->base.'/account');
    }

    public function test_place_order_rechecks_stock_and_keeps_the_form_on_validation_errors(): void
    {
        $jug = $this->product('Stone pouring jug', 198000, 2);
        $jugVariant = $this->defaultVariantId($jug);
        $this->customer('Arjun Rao', 'arjun@example.test');
        $this->signIn('arjun@example.test');
        $this->post($this->base.'/cart/add', ['product_id' => $jug->id, 'quantity' => 2])->assertSessionHasNoErrors();

        $this->post($this->base.'/checkout', $this->address(['shipping_phone' => '', 'payment_method' => 'cod', 'notes' => str_repeat('a', 1001)]))
            ->assertSessionHasErrors(['shipping_phone' => 'Enter a phone number.', 'notes']);
        $this->get($this->base.'/checkout')->assertOk()
            ->assertSee('value="cod" checked', false)->assertSee('Check 2 fields to place your order');

        // Someone else bought one while this shopper was at checkout.
        $this->inTenant(function () use ($jug, $jugVariant): void {
            SiteProductVariant::whereKey($jugVariant)->update(['stock_quantity' => 1]);
            SiteProduct::whereKey($jug->id)->update(['stock_quantity' => 1]);
        });
        $item = $this->inTenant(fn () => CartItem::where('product_id', $jug->id)->sole());
        $this->post($this->base.'/checkout', $this->address())
            ->assertRedirect($this->base.'/cart')
            ->assertSessionHasErrors(['items.'.$item->id => 'Only 1 left of Stone pouring jug. Lower the quantity to check out.']);
        $this->assertSame(0, $this->inTenant(fn () => Order::count()));
        $this->assertSame([1, 1], $this->stockOf($jug, $jugVariant));
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/cart');

        $this->patch($this->base.'/cart/items/'.$item->id, ['quantity' => 1])->assertSessionHasNoErrors();
        $response = $this->post($this->base.'/checkout', $this->address());
        $order = $this->inTenant(fn () => Order::sole());
        $response->assertRedirect($this->base.'/order/'.$order->order_number.'/confirmation');
        $this->assertSame(198000, (int) $order->total_minor);
        $this->assertSame([0, 0], $this->stockOf($jug, $jugVariant));
        $this->assertSame(0, $this->inTenant(fn () => CartItem::count()));
        $line = $this->inTenant(fn () => OrderItem::sole());
        $this->assertSame([$jugVariant, '', ''], [$line->variant_id, $line->variant_title, $line->sku]);
        $this->get($this->base.'/order/'.$order->order_number.'/confirmation')->assertOk()
            ->assertSee($order->order_number)->assertSee('Thank you, Arjun')->assertSee('₹1,980')->assertDontSee('sfc-variant', false);
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/cart');
    }

    public function test_checkout_takes_stock_from_each_variant_keeps_the_product_total_and_snapshots_the_line(): void
    {
        $indigo = $this->media('indigo');
        [$saree, $v] = $this->saree([
            'Indigo / S' => ['stock_quantity' => 3, 'media_id' => $indigo->id],
            'Rust / S' => ['stock_quantity' => 2],
            'Rust / M' => ['stock_quantity' => 7, 'is_active' => false],
        ]);
        $this->customer('Arjun Rao', 'arjun@example.test');
        $this->signIn('arjun@example.test');
        $this->post($this->base.'/cart/add', ['product_id' => $saree->id, 'variant_id' => $v['Indigo / S']->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post($this->base.'/cart/add', ['product_id' => $saree->id, 'variant_id' => $v['Rust / S']->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $rustLine = $this->inTenant(fn () => CartItem::where('variant_id', $v['Rust / S']->id)->sole());

        // Another shopper bought a Rust / S meanwhile: only that line is refused and nothing is written.
        $this->inTenant(fn () => SiteProductVariant::whereKey($v['Rust / S']->id)->update(['stock_quantity' => 1]));
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'cod']))
            ->assertRedirect($this->base.'/cart')
            ->assertSessionHasErrors(['items.'.$rustLine->id => 'Only 1 left of Chanderi saree (Rust / S). Lower the quantity to check out.']);
        $this->assertSame(0, $this->inTenant(fn () => Order::count()));
        $this->assertSame(3, $this->variantStock($v['Indigo / S']));

        $this->patch($this->base.'/cart/items/'.$rustLine->id, ['quantity' => 1])->assertSessionHasNoErrors();
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'cod']));
        $order = $this->inTenant(fn () => Order::with(['items' => fn ($query) => $query->orderBy('id')])->sole());

        $this->assertSame(185000 * 3, (int) $order->total_minor);
        $this->assertSame([1, 0, 7], [$this->variantStock($v['Indigo / S']), $this->variantStock($v['Rust / S']), $this->variantStock($v['Rust / M'])]);
        $this->assertSame(1, $this->inTenant(fn () => (int) SiteProduct::find($saree->id)->stock_quantity), 'Total = active variants only.');
        $this->assertSame([
            [$v['Indigo / S']->id, 'Chanderi saree', 'Indigo / S', 'VK-IND-S', 'sites/test/indigo-400.jpg', 2],
            [$v['Rust / S']->id, 'Chanderi saree', 'Rust / S', 'VK-RUS-S', null, 1],
        ], $order->items->map(fn (OrderItem $item): array => [
            $item->variant_id, $item->product_name, $item->variant_title, $item->sku, $item->product_image_path, $item->quantity,
        ])->all());

        $this->get($this->base.'/order/'.$order->order_number.'/confirmation')->assertOk()
            ->assertSeeInOrder(['Chanderi saree', 'Indigo / S', 'Qty 2', 'Chanderi saree', 'Rust / S', 'Qty 1'])
            ->assertSee('storage/sites/test/indigo-400.jpg');
        $show = $this->base.'/account/orders/'.$order->order_number;
        $this->get($show)->assertOk()->assertSee('Indigo / S')->assertSee('Rust / S')
            ->assertSee('/products/chanderi-saree?variant='.$v['Indigo / S']->id, false);

        // Reviews are per product: two variants of one product still get one review form.
        $this->inTenant(function () use ($order): void {
            $order->update(['status' => Order::STATUS_DELIVERED]);
            $order->addStatusEntry(Order::STATUS_DELIVERED, null, 'Owner');
        });
        $page = $this->get($show)->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, 'Review the Chanderi saree'));
        $this->post($show.'/review', ['product_id' => $saree->id, 'rating' => 5])->assertRedirect($show)->assertSessionHasNoErrors();
        $this->assertSame(1, substr_count($this->get($show)->getContent(), 'You reviewed this piece.'));
    }

    public function test_checkout_waits_for_variant_row_locks_and_sees_the_stock_left_after_them(): void
    {
        [$saree, $v] = $this->saree(['Indigo / S' => ['stock_quantity' => 1], 'Rust / S' => ['stock_quantity' => 4]]);
        $customer = $this->customer('Arjun Rao', 'arjun@example.test');
        $this->inTenant(function () use ($customer, $saree, $v): void {
            $cart = Cart::create(['customer_id' => $customer->id]);
            foreach (['Rust / S', 'Indigo / S'] as $title) {
                CartItem::create(['cart_id' => $cart->id, 'product_id' => $saree->id, 'variant_id' => $v[$title]->id, 'quantity' => 1, 'unit_price_minor' => 185000]);
            }
        });
        $placeOrder = fn () => $this->inTenant(function () use ($customer): Order {
            DB::statement("set lock_timeout = '400ms'");
            try {
                return app(CheckoutService::class)->placeOrder(Customer::find($customer->id), Cart::where('customer_id', $customer->id)->sole(), $this->address(['payment_method' => 'cod']));
            } finally {
                DB::statement('set lock_timeout = 0');
            }
        });

        // A second connection is mid-checkout and holds the Indigo / S row.
        config()->set('database.connections.other_shopper', config('database.connections.'.DB::getDefaultConnection()));
        $other = DB::connection('other_shopper');
        $table = '"'.$this->store->schema_name.'".site_product_variants';
        $other->beginTransaction();
        try {
            $other->select('select id from '.$table.' where id = ? for update', [$v['Indigo / S']->id]);
            try {
                $placeOrder();
                $this->fail('Checkout must wait for the variant row lock.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->getCode(), $e->getMessage());
            }
            $this->assertSame(0, $this->inTenant(fn () => Order::count()));
            $this->assertSame([1, 4], [$this->variantStock($v['Indigo / S']), $this->variantStock($v['Rust / S'])]);

            // The other shopper buys the last Indigo / S and commits.
            $other->update('update '.$table.' set stock_quantity = stock_quantity - 1 where id = ?', [$v['Indigo / S']->id]);
            $other->commit();
        } finally {
            if ($other->transactionLevel() > 0) {
                $other->rollBack();
            }
            DB::purge('other_shopper');
        }

        // Checkout reads the stock under its own lock, so it sees the sale and refuses the line.
        try {
            $placeOrder();
            $this->fail('The sold-out line must stop the order.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame(['Chanderi saree (Indigo / S) has sold out. Remove it to check out.'], array_values($e->errors())[0]);
        }
        $this->assertSame(0, $this->inTenant(fn () => Order::count()));
        $this->assertSame([0, 4], [$this->variantStock($v['Indigo / S']), $this->variantStock($v['Rust / S'])]);
    }

    public function test_order_lines_keep_the_variant_bought_after_the_variant_and_product_are_deleted(): void
    {
        [$saree, $v] = $this->saree(['Indigo / S' => ['stock_quantity' => 3], 'Rust / S' => ['stock_quantity' => 2]]);
        $this->customer('Arjun Rao', 'arjun@example.test');
        $this->signIn('arjun@example.test');
        $this->post($this->base.'/cart/add', ['product_id' => $saree->id, 'variant_id' => $v['Indigo / S']->id]);
        $this->post($this->base.'/cart/add', ['product_id' => $saree->id, 'variant_id' => $v['Rust / S']->id]);
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'cod']));
        $order = $this->inTenant(fn () => Order::sole());

        $this->inTenant(fn () => SiteProductVariant::whereKey($v['Indigo / S']->id)->delete());
        $line = $this->inTenant(fn () => OrderItem::where('sku', 'VK-IND-S')->sole());
        $this->assertSame([null, $saree->id, 'Indigo / S'], [$line->variant_id, $line->product_id, $line->variant_title]);

        $show = $this->base.'/account/orders/'.$order->order_number;
        $this->get($show)->assertOk()->assertSeeInOrder(['Chanderi saree', 'Indigo / S', 'Chanderi saree', 'Rust / S']);
        $admin = 'http://127.0.0.1/sites/'.$this->store->id.'/orders/'.$order->id;
        $this->actingAs($this->owner)->get($admin)->assertOk()
            ->assertSee('Indigo / S · SKU VK-IND-S')->assertSee('Rust / S · SKU VK-RUS-S');

        // Cancelling puts back what still exists (Rust / S) and skips the deleted variant.
        $this->patch($admin.'/status', ['status' => 'cancelled'])->assertRedirect($admin)->assertSessionHasNoErrors();
        $this->assertSame(2, $this->variantStock($v['Rust / S']));
        $this->assertSame(2, $this->inTenant(fn () => (int) SiteProduct::find($saree->id)->stock_quantity));

        $this->inTenant(fn () => SiteProduct::whereKey($saree->id)->delete());
        $this->get($show)->assertOk()->assertSee('Indigo / S')->assertSee('Rust / S')
            ->assertDontSee('/products/chanderi-saree', false);
    }

    public function test_legacy_cart_rows_migrated_to_the_default_variant_still_check_out(): void
    {
        $vase = $this->product('Sand bud vase', 145000, 4);
        $arjun = $this->customer('Arjun Rao', 'arjun@example.test');
        $migration = require base_path('database/migrations/tenant/Ecommerce/2026_12_05_000004_add_variants_to_cart_and_order_items.php');

        // A cart line written before variants existed, then the variants migration.
        $this->inTenant(function () use ($migration, $arjun, $vase): void {
            $migration->down();
            $cart = Cart::create(['customer_id' => $arjun->id]);
            DB::table('cart_items')->insert([
                'cart_id' => $cart->id, 'product_id' => $vase->id, 'quantity' => 2, 'unit_price_minor' => 145000,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $migration->up();
        });
        $default = $this->defaultVariantId($vase);
        $this->assertSame($default, $this->inTenant(fn () => CartItem::sole()->variant_id));

        $this->signIn('arjun@example.test');
        $this->get($this->base.'/cart')->assertOk()->assertSee('Sand bud vase')->assertSee('₹2,900');
        $this->post($this->base.'/checkout', $this->address(['payment_method' => 'cod']))->assertSessionHasNoErrors();
        $line = $this->inTenant(fn () => OrderItem::sole());
        $this->assertSame([$vase->id, $default, '', 2], [$line->product_id, $line->variant_id, $line->variant_title, $line->quantity]);
        $this->assertSame([2, 2], $this->stockOf($vase, $default));
    }

    public function test_reviews_come_from_delivered_orders_once_and_tracking_reads_oldest_first(): void
    {
        $bowl = $this->product('Sage serving bowl', 240000, 5);
        $cup = $this->product('Ink espresso cup', 62000, 8);
        $other = $this->product('Clay dinner plate', 110000, 8);
        $this->customer('Priya Nair', 'priya@example.test');
        $this->signIn('priya@example.test');
        $this->post($this->base.'/cart/add', ['product_id' => $bowl->id, 'quantity' => 1]);
        $this->post($this->base.'/cart/add', ['product_id' => $cup->id, 'quantity' => 2]);
        $this->post($this->base.'/checkout', $this->address());
        $order = $this->inTenant(fn () => Order::sole());
        $show = $this->base.'/account/orders/'.$order->order_number;
        $review = $show.'/review';

        $this->get($this->base.'/account/orders')->assertOk()->assertSee('3 items')->assertSee('₹3,640');
        $this->post($review, ['product_id' => $bowl->id, 'rating' => 5])
            ->assertSessionHasErrors(['review' => 'You can review pieces once this order has been delivered.']);
        $this->get($show)->assertOk()->assertSee('You can review pieces once this order has been delivered.')
            ->assertSee('You can review these pieces once the order is delivered.')->assertDontSee('Review the Sage serving bowl');

        $this->inTenant(function () use ($order): void {
            foreach ([Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_DELIVERED] as $status) {
                $order->update(['status' => $status]);
                $order->addStatusEntry($status, $status === Order::STATUS_SHIPPED ? 'Sent with Delhivery' : null, 'Owner');
            }
        });
        $this->get($show)->assertOk()
            ->assertSeeInOrder(['Placed', 'Confirmed', 'Processing', 'Shipped', 'Sent with Delhivery', 'Delivered'])
            ->assertSee('Review the Sage serving bowl')->assertDontSee('name="rating" value="5" checked', false);

        $this->post($review, ['product_id' => $other->id, 'rating' => 4])->assertSessionHasErrors('product_id');
        $this->post($review, ['product_id' => $bowl->id])->assertSessionHasErrors(['rating' => 'Choose a rating from 1 to 5 stars.']);
        $this->post($review, ['product_id' => $bowl->id, 'rating' => 5, 'title' => 'Lovely colour in daylight'])
            ->assertRedirect($show)->assertSessionHasNoErrors();
        $this->post($review, ['product_id' => $bowl->id, 'rating' => 1])
            ->assertSessionHasErrors(['review' => "You've already reviewed this piece. Each piece can be reviewed once."]);
        $this->assertSame(5, (int) $this->inTenant(fn () => Review::sole()->rating));

        $this->get($show)->assertSee('You reviewed this piece.')->assertDontSee('Review the Sage serving bowl');
        $this->get($this->base.'/products/sage-serving-bowl')->assertOk()
            ->assertSee('Lovely colour in daylight')->assertSee('Priya Nair')->assertSee('5.0 out of 5');
        $this->get($this->base.'/account')->assertOk()->assertSee($order->order_number)->assertSee('Delivered');
    }

    public function test_missing_pages_in_a_published_store_use_the_store_404(): void
    {
        $this->get($this->base.'/products/no-such-piece')->assertNotFound()
            ->assertSee('Kora Test Goods')->assertSee("We couldn't find that page", false);

        $this->customer('Priya Nair', 'priya@example.test');
        $this->signIn('priya@example.test');
        $this->get($this->base.'/account/orders/ORD-NOTMINE1')->assertNotFound()->assertSee('Kora Test Goods');
        $this->get($this->base.'/account/orders')->assertOk()->assertSee('No orders yet');
    }

    private function address(array $overrides = []): array
    {
        return $overrides + [
            'shipping_name' => 'Priya Nair', 'shipping_phone' => '+91 98201 44617',
            'shipping_address' => 'Flat 3B, 14 Lane 6, Koregaon Park', 'shipping_city' => 'Pune',
            'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001',
            'payment_method' => 'mock_gateway', 'save_address' => '1',
        ];
    }

    private function signIn(string $email): void
    {
        $this->post($this->base.'/account/login', ['email' => $email, 'password' => 'correct-horse-9'])
            ->assertRedirect($this->base.'/account');
    }

    private function customer(string $name, string $email): Customer
    {
        return $this->inTenant(fn () => Customer::create(['name' => $name, 'email' => $email, 'password' => 'correct-horse-9']));
    }

    /** A product without options: one "Default" variant carrying its stock (the catalogue invariant). */
    private function product(string $name, int $priceMinor, int $stock, string $status = 'published', ?string $imagePath = null): SiteProduct
    {
        return $this->inTenant(function () use ($name, $priceMinor, $stock, $status, $imagePath): SiteProduct {
            $product = SiteProduct::create([
                'slug' => Str::slug($name), 'name' => $name, 'description' => $name.' made in small batches.',
                'price_minor' => $priceMinor, 'currency' => 'INR', 'stock_quantity' => $stock, 'status' => $status,
                'image_path' => $imagePath,
            ]);
            SiteProductVariant::create(['product_id' => $product->id, 'title' => 'Default', 'stock_quantity' => $stock, 'position' => 0]);

            return $product;
        });
    }

    /**
     * "Chanderi saree" (₹1,850) with Colour (Indigo, Rust) and Size (S, M) options and the given
     * variants, title => attributes; SKUs read VK-IND-S. The total is set from the active variants.
     *
     * @return array{0: SiteProduct, 1: array<string, SiteProductVariant>}
     */
    private function saree(array $variants, ?int $galleryMediaId = null): array
    {
        return $this->inTenant(function () use ($variants, $galleryMediaId): array {
            $product = SiteProduct::create([
                'slug' => 'chanderi-saree', 'name' => 'Chanderi saree', 'description' => 'Handwoven in Chanderi.',
                'price_minor' => 185000, 'currency' => 'INR', 'stock_quantity' => 0, 'status' => 'published',
            ]);
            SiteProductOption::create(['product_id' => $product->id, 'name' => 'Colour', 'position' => 0,
                'values' => [['label' => 'Indigo', 'swatch' => '#2e3a5c'], ['label' => 'Rust', 'swatch' => '#a4462a']]]);
            SiteProductOption::create(['product_id' => $product->id, 'name' => 'Size', 'position' => 1,
                'values' => [['label' => 'S'], ['label' => 'M']]]);
            if ($galleryMediaId !== null) {
                SiteProductImage::create(['product_id' => $product->id, 'media_id' => $galleryMediaId, 'sort_order' => 0]);
            }
            $made = [];
            $position = 0;
            foreach ($variants as $title => $attributes) {
                [$colour, $size] = explode(' / ', $title);
                $made[$title] = SiteProductVariant::create($attributes + [
                    'product_id' => $product->id, 'title' => $title, 'option_values' => ['Colour' => $colour, 'Size' => $size],
                    'sku' => 'VK-'.strtoupper(substr($colour, 0, 3)).'-'.$size, 'position' => $position++,
                ]);
            }
            $product->update(['stock_quantity' => Stock::total(array_map(fn (SiteProductVariant $variant) => $variant->fresh(), $made))]);

            return [$product->fresh(), $made];
        });
    }

    /** A library picture with 200, 400 and 1600 wide copies. */
    private function media(string $name): SiteMedia
    {
        return $this->inTenant(fn () => SiteMedia::create([
            'path' => 'sites/test/'.$name.'-1600.jpg', 'name' => $name.'.jpg', 'width' => 1600, 'height' => 1600, 'bytes' => 1000, 'mime' => 'image/jpeg',
            'widths' => [200 => 'sites/test/'.$name.'-200.jpg', 400 => 'sites/test/'.$name.'-400.jpg', 1600 => 'sites/test/'.$name.'-1600.jpg'],
        ]));
    }

    private function defaultVariantId(SiteProduct $product): int
    {
        return $this->inTenant(fn () => $this->defaultVariantIdInTenant($product));
    }

    private function defaultVariantIdInTenant(SiteProduct $product): int
    {
        return (int) SiteProductVariant::where('product_id', $product->id)->sole()->id;
    }

    private function variantStock(SiteProductVariant $variant): int
    {
        return $this->inTenant(fn () => (int) SiteProductVariant::find($variant->id)->stock_quantity);
    }

    /** @return array{0: int, 1: int} product total, variant stock */
    private function stockOf(SiteProduct $product, int $variantId): array
    {
        return $this->inTenant(fn () => [
            (int) SiteProduct::find($product->id)->stock_quantity,
            (int) SiteProductVariant::find($variantId)->stock_quantity,
        ]);
    }

    /** @return list<array{0: int, 1: int, 2: int}> variant id, quantity, unit price, by variant id */
    private function cartLines(): array
    {
        return $this->inTenant(fn () => CartItem::orderBy('variant_id')->get()
            ->map(fn (CartItem $item): array => [$item->variant_id, $item->quantity, $item->unit_price_minor])->all());
    }

    private function inTenant(callable $callback): mixed
    {
        tenancy()->initialize($this->store);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    private function publishedStore(string $slug): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Kora Test Goods', 'domain' => $slug, 'schema_name' => 'public', 'owner_id' => 0,
        ], 'ecommerce');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $tenant->refresh();
        // The starter pages carry the store's name ("Kora Test Goods") in the header; publish them.
        app(SitePageService::class)->publish($this->owner, $tenant);

        return $tenant;
    }
}

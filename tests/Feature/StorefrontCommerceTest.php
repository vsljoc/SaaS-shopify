<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\Review;
use App\Models\User;
use App\Repositories\SiteProductRepository;
use App\Services\SitePresentationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Shopper flows on a published store: stock-checked cart, guest sign-in to checkout with the cart
 * kept, locked stock at order time, reviews from delivered orders, tracking order, store 404.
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
        $this->post($this->base.'/cart/add', ['product_id' => $draft->id, 'quantity' => 1])->assertSessionHasErrors('product_id');
        $this->post($this->base.'/cart/add', ['product_id' => $cups->id, 'quantity' => 1])->assertSessionHasErrors('quantity');

        $item = $this->inTenant(fn () => CartItem::where('product_id', $vase->id)->sole());
        $this->assertSame(2, (int) $item->quantity);

        $this->patch($this->base.'/cart/items/'.$item->id, ['quantity' => 4])->assertSessionHasErrors('items.'.$item->id);
        $this->patch($this->base.'/cart/items/'.$item->id, ['quantity' => 3])->assertSessionHasNoErrors();
        $this->get($this->base.'/cart')->assertOk()->assertSee('Sand bud vase')->assertSee('₹4,350')
            ->assertSee('Sign in to check out')->assertDontSee('Private glaze test');
    }

    public function test_guest_signs_in_to_checkout_and_keeps_the_guest_cart(): void
    {
        $vase = $this->product('Sand bud vase', 145000, 5);
        $mug = $this->product('Ink mug', 89000, 10);
        $priya = $this->customer('Priya Nair', 'priya@example.test');
        $this->inTenant(function () use ($priya, $mug): void {
            $cart = Cart::create(['customer_id' => $priya->id]);
            CartItem::create(['cart_id' => $cart->id, 'product_id' => $mug->id, 'quantity' => 1, 'unit_price_minor' => 89000]);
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
        $this->customer('Arjun Rao', 'arjun@example.test');
        $this->signIn('arjun@example.test');
        $this->post($this->base.'/cart/add', ['product_id' => $jug->id, 'quantity' => 2])->assertSessionHasNoErrors();

        $this->post($this->base.'/checkout', $this->address(['shipping_phone' => '', 'payment_method' => 'cod', 'notes' => str_repeat('a', 1001)]))
            ->assertSessionHasErrors(['shipping_phone' => 'Enter a phone number.', 'notes']);
        $this->get($this->base.'/checkout')->assertOk()
            ->assertSee('value="cod" checked', false)->assertSee('Check 2 fields to place your order');

        // Someone else bought one while this shopper was at checkout.
        $this->inTenant(fn () => SiteProduct::whereKey($jug->id)->update(['stock_quantity' => 1]));
        $this->post($this->base.'/checkout', $this->address())
            ->assertRedirect($this->base.'/cart')->assertSessionHasErrors();
        $this->assertSame(0, $this->inTenant(fn () => Order::count()));
        $this->assertSame(1, (int) $this->inTenant(fn () => SiteProduct::find($jug->id)->stock_quantity));
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/cart');

        $item = $this->inTenant(fn () => CartItem::where('product_id', $jug->id)->sole());
        $this->patch($this->base.'/cart/items/'.$item->id, ['quantity' => 1])->assertSessionHasNoErrors();
        $response = $this->post($this->base.'/checkout', $this->address());
        $order = $this->inTenant(fn () => Order::sole());
        $response->assertRedirect($this->base.'/order/'.$order->order_number.'/confirmation');
        $this->assertSame(198000, (int) $order->total_minor);
        $this->assertSame(0, (int) $this->inTenant(fn () => SiteProduct::find($jug->id)->stock_quantity));
        $this->assertSame(0, $this->inTenant(fn () => CartItem::count()));
        $this->get($this->base.'/order/'.$order->order_number.'/confirmation')->assertOk()
            ->assertSee($order->order_number)->assertSee('Thank you, Arjun')->assertSee('₹1,980');
        $this->get($this->base.'/checkout')->assertRedirect($this->base.'/cart');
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

    private function product(string $name, int $priceMinor, int $stock, string $status = 'published'): SiteProduct
    {
        return app(SiteProductRepository::class)->create($this->store, [
            'name' => $name, 'description' => $name.' made in small batches.',
            'price_minor' => $priceMinor, 'stock_quantity' => $stock, 'status' => $status,
        ]);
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
        $presentation = app(SitePresentationService::class);
        $presentation->save($this->owner, $tenant, [
            'template_key' => 'ecommerce-modern-store', 'brand_name' => 'Kora Test Goods',
            'headline' => 'Thrown by hand', 'intro' => 'Stoneware for the table.',
            'about' => 'A two-person studio.', 'contact_email' => 'hello@example.test',
        ]);
        $presentation->publish($this->owner, $tenant);

        return $tenant;
    }
}

<?php

namespace Tests\Feature;

use App\Billing\FeatureCatalog;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderItem;
use App\Models\Tenant\PaymentGatewaySetting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * The merchant's order desk and payment settings, and the platform plan catalogue pages.
 * Runs against disposable PostgreSQL schemas, like TenantProvisioningTest.
 */
class StoreOperationsTest extends TestCase
{
    private array $schemas = [];
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'ops_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        config()->set('session.driver', 'database');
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

    public function test_orders_list_and_status_moves_follow_the_allowed_steps_and_cancel_restocks(): void
    {
        $store = $this->store('ops-orders');
        ['order' => $orderId, 'product' => $productId] = $this->seedOrder($store, 'cod', Order::PAYMENT_UNPAID, Order::STATUS_PENDING, stock: 5, quantity: 2);
        $base = 'http://127.0.0.1/sites/'.$store->id.'/orders';
        $this->actingAs($this->owner);

        $this->get($base)->assertOk()
            ->assertSee('ORD-TEST0001')->assertSee('To confirm')->assertSee('Returned')->assertSee('2 items')->assertSee('₹2,900');
        $this->get($base.'?status=returned')->assertOk()->assertSee('No returned orders');
        $this->get($base.'/'.$orderId)->assertOk()->assertSee('Mark as confirmed')->assertSee('Cancel order');

        $this->patch($base.'/'.$orderId.'/status', ['status' => 'processing', 'note' => 'Packed today'])
            ->assertRedirect($base.'/'.$orderId)->assertSessionHas('status');
        $this->assertSame('processing', $this->read($store, fn () => Order::find($orderId)->status));
        $entry = $this->read($store, fn () => Order::find($orderId)->statusHistory()->first());
        $this->assertSame(['processing', 'Packed today', $this->owner->name], [$entry->status, $entry->note, $entry->changed_by]);
        // History is stamped by the app clock, in the same zone as the order's own timestamps.
        $updatedAt = $this->read($store, fn () => Order::find($orderId)->updated_at);
        $this->assertLessThan(120, abs($entry->created_at->diffInSeconds($updatedAt)));

        // Backwards is not a step; nothing changes.
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'pending'])->assertSessionHasErrors('status');
        $this->assertSame('processing', $this->read($store, fn () => Order::find($orderId)->status));

        // Cancelling puts the two pieces back.
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'cancelled'])->assertRedirect();
        $this->assertSame('cancelled', $this->read($store, fn () => Order::find($orderId)->status));
        $this->assertSame(7, $this->read($store, fn () => SiteProduct::find($productId)->stock_quantity));

        // Cancelled is final, and stock is not restored twice.
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'cancelled'])->assertSessionHasErrors('status');
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'confirmed'])->assertSessionHasErrors('status');
        $this->assertSame(7, $this->read($store, fn () => SiteProduct::find($productId)->stock_quantity));
        $this->get($base.'/'.$orderId)->assertOk()->assertSee('Cancelled orders stay as they are.')->assertDontSee('Update status');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($base)->assertForbidden();
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'confirmed'])->assertForbidden();
    }

    public function test_only_unpaid_cash_on_delivery_orders_can_be_marked_paid(): void
    {
        $store = $this->store('ops-paid');
        ['order' => $cod] = $this->seedOrder($store, 'cod', Order::PAYMENT_UNPAID, Order::STATUS_DELIVERED, number: 'ORD-TEST0002');
        ['order' => $online] = $this->seedOrder($store, 'mock_gateway', Order::PAYMENT_PAID, Order::STATUS_CONFIRMED, number: 'ORD-TEST0003');
        $base = 'http://127.0.0.1/sites/'.$store->id.'/orders/';
        $this->actingAs($this->owner);

        $this->get($base.$cod)->assertOk()->assertSee('Mark as paid');
        $this->patch($base.$cod.'/paid')->assertRedirect($base.$cod)->assertSessionHas('status');
        $order = $this->read($store, fn () => Order::with('statusHistory')->find($cod));
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('delivered', $order->status);
        $this->assertSame('Cash payment received', $order->statusHistory->first()->note);

        $this->patch($base.$cod.'/paid')->assertSessionHasErrors('payment');
        $this->patch($base.$online.'/paid')->assertSessionHasErrors('payment');
        $this->get($base.$online)->assertOk()->assertDontSee('Mark as paid')->assertSee('mock_pay_••••••••');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->patch($base.$cod.'/paid')->assertForbidden();
    }

    public function test_payment_settings_never_show_secrets_keep_them_when_left_empty_and_need_keys_for_live(): void
    {
        $store = $this->store('ops-pay');
        $url = 'http://127.0.0.1/sites/'.$store->id.'/payment-settings';
        $this->actingAs($this->owner);

        $this->get($url)->assertOk()->assertSee('Online payments are simulated')->assertSee('Not set up');
        $this->assertSame(0, $this->read($store, fn () => PaymentGatewaySetting::count()), 'Viewing the page must not create rows.');

        $this->from($url)->put($url, [
            'provider' => 'razorpay', 'is_active' => '0', 'is_test_mode' => '1',
            'api_key' => 'rzp_test_KEY123', 'api_secret' => 'secret-value-one', 'webhook_secret' => '',
        ])->assertRedirect($url)->assertSessionHas('status');
        $this->get($url)->assertOk()->assertSee('2 of 3 keys saved')
            ->assertDontSee('rzp_test_KEY123')->assertDontSee('secret-value-one');

        // Saving the mode and switch with empty key fields keeps the saved keys.
        $this->from($url)->put($url, ['provider' => 'razorpay', 'is_active' => '1', 'is_test_mode' => '1', 'api_key' => '', 'api_secret' => ''])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $saved = $this->read($store, fn () => PaymentGatewaySetting::where('provider', 'razorpay')->sole());
        $this->assertSame(['rzp_test_KEY123', 'secret-value-one', true], [$saved->api_key, $saved->api_secret, $saved->is_active]);

        // Live mode needs a key and secret; the error lands in Stripe's own bag and nothing is saved.
        $this->from($url)->put($url, ['provider' => 'stripe', 'is_active' => '0', 'is_test_mode' => '0', 'webhook_secret' => 'whsec_only'])
            ->assertRedirect($url)->assertSessionHasErrors(['api_key', 'api_secret'], null, 'stripe');
        $this->assertSame(0, $this->read($store, fn () => PaymentGatewaySetting::where('provider', 'stripe')->count()));
        $this->assertNull(session()->getOldInput('webhook_secret'), 'Secrets are never flashed back.');

        $this->from($url)->put($url, ['provider' => 'stripe', 'is_test_mode' => '1', 'api_secret' => str_repeat('x', 501)])
            ->assertSessionHasErrors(['api_secret'], null, 'stripe');
        $this->assertNull(session()->getOldInput('api_secret'));

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($url)->assertForbidden();
        $this->put($url, ['provider' => 'razorpay', 'is_test_mode' => '1'])->assertForbidden();
    }

    public function test_plan_list_shows_prices_and_features_and_create_form_keeps_input(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $payload = [
            'code' => 'store-starter', 'name' => 'Store Starter', 'category' => 'ecommerce', 'version' => 2, 'active' => 1,
            'prices' => ['INR' => ['monthly' => 49900, 'annual' => 499000], 'USD' => ['monthly' => 950, 'annual' => 9000]],
            'features' => array_map(static fn (string $key): array => [
                'key' => $key,
                'enabled' => in_array($key, ['site.ecommerce', 'products.count', 'storage.media_bytes'], true) ? 1 : 0,
                'limit' => ['products.count' => 100, 'storage.media_bytes' => 2147483648][$key] ?? null,
            ], FeatureCatalog::KEYS),
        ];
        $this->actingAs($superAdmin)->get(route('platform.plans.index'))->assertOk()->assertSee('No plans yet');
        $this->post(route('platform.plans.store'), $payload)->assertRedirectToRoute('platform.plans.index');
        $this->get(route('platform.plans.index'))->assertOk()
            ->assertSee('Store Starter')->assertSee('₹499')->assertSee('₹4,990')->assertSee('$9.50')->assertSee('$90')
            ->assertSee('100 products')->assertSee('2 GB')->assertSee('<span class="num">3</span> of 20 features', false);

        $create = route('platform.plans.create');
        $bad = ['code' => 'Store Starter', 'category' => 'dynamic_website'] + $payload;
        unset($bad['prices']['USD']['annual']);
        $this->from($create)->post(route('platform.plans.store'), $bad)->assertRedirect($create)->assertSessionHasErrors([
            'code' => 'Use lowercase letters, numbers and hyphens, for example store-starter.',
            'prices.USD.annual' => 'Enter the USD annual price in cents. Use 0 for free.',
        ]);
        $this->get($create)->assertOk()
            ->assertSee('value="dynamic_website" checked', false)
            ->assertSee('value="Store Starter"', false)
            ->assertSee('Fix 2 fields before creating this version.');

        $this->post(route('platform.plans.store'), $payload)->assertSessionHasErrors([
            'version' => 'Version 2 of store-starter already exists for online stores. Use the next version number.',
        ]);
    }

    private function store(string $slug): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Ops store', 'domain' => $slug, 'schema_name' => 'public', 'owner_id' => 0,
        ], 'ecommerce');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();

        return $tenant->refresh();
    }

    /** @return array{order: int, product: int} */
    private function seedOrder(Tenant $store, string $method, string $payment, string $status, int $stock = 5, int $quantity = 2, string $number = 'ORD-TEST0001'): array
    {
        return $this->read($store, function () use ($method, $payment, $status, $stock, $quantity, $number): array {
            $product = SiteProduct::query()->firstOrCreate(['slug' => 'sand-bud-vase'], [
                'name' => 'Sand bud vase', 'description' => 'Vase', 'price_minor' => 145000, 'currency' => 'INR',
                'stock_quantity' => $stock, 'status' => 'published',
            ]);
            $customer = Customer::query()->firstOrCreate(['email' => 'priya@example.test'], [
                'name' => 'Priya Nair', 'password' => 'not-used-here', 'phone' => '+91 98450 31872',
            ]);
            $order = Order::create([
                'order_number' => $number, 'customer_id' => $customer->id, 'status' => $status,
                'payment_status' => $payment, 'payment_method' => $method,
                'payment_reference' => $method === 'mock_gateway' ? 'mock_pay_3e91c0a7d45f8b26' : null,
                'subtotal_minor' => 145000 * $quantity, 'total_minor' => 145000 * $quantity, 'currency' => 'INR',
                'shipping_name' => 'Priya Nair', 'shipping_phone' => '+91 98450 31872', 'shipping_address' => '14, 2nd Cross',
                'shipping_city' => 'Bengaluru', 'shipping_state' => 'Karnataka', 'shipping_postal_code' => '560038',
            ]);
            OrderItem::create([
                'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
                'quantity' => $quantity, 'unit_price_minor' => 145000, 'line_total_minor' => 145000 * $quantity,
            ]);
            $order->addStatusEntry(Order::STATUS_PENDING, 'Order placed');

            return ['order' => $order->id, 'product' => $product->id];
        });
    }

    private function read(Tenant $store, callable $callback): mixed
    {
        tenancy()->initialize($store);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}

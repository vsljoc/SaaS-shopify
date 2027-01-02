<?php

namespace Tests\Feature;

use App\Billing\FeatureCatalog;
use App\Models\BillingPlan;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderItem;
use App\Models\Tenant\PaymentGatewaySetting;
use App\Models\Tenant\SiteProductOption;
use App\Models\Tenant\SiteProductVariant;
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

    public function test_orders_are_found_by_stage_words_payment_and_day(): void
    {
        $store = $this->store('ops-find');
        ['order' => $id] = $this->seedOrder($store, 'cod', Order::PAYMENT_UNPAID, Order::STATUS_PENDING, stock: 5, quantity: 1);
        $number = $this->read($store, fn () => Order::find($id)->order_number);
        $base = 'http://127.0.0.1/sites/'.$store->id.'/orders';
        $this->actingAs($this->owner);

        $this->get($base.'?status=to-confirm')->assertOk()->assertSee($number);
        $this->get($base.'?status=delivered')->assertOk()->assertDontSee($number);
        $this->get($base.'?q='.urlencode(mb_strtolower($number)))->assertOk()->assertSee($number);
        $this->get($base.'?q=nobody-at-all')->assertOk()->assertDontSee($number);
        $this->get($base.'?method=cod&payment=unpaid&days=7')->assertOk()->assertSee($number);
        $this->get($base.'?payment=paid')->assertOk()->assertDontSee($number);
        $this->read($store, fn () => Order::query()->whereKey($id)->update(['created_at' => now()->subDays(40)]));
        $this->get($base.'?days=30')->assertOk()->assertDontSee($number);
    }

    public function test_orders_list_and_status_moves_follow_the_allowed_steps_and_cancel_restocks(): void
    {
        $store = $this->store('ops-orders');
        ['order' => $orderId, 'product' => $productId] = $this->seedOrder($store, 'cod', Order::PAYMENT_UNPAID, Order::STATUS_PENDING, stock: 5, quantity: 2);
        $base = 'http://127.0.0.1/sites/'.$store->id.'/orders';
        $this->actingAs($this->owner);

        $this->get($base)->assertOk()
            ->assertSee('ORD-TEST0001')->assertSee('To confirm')->assertSee('Cancelled or returned')->assertSee('2 items')->assertSee('₹2,900');
        $this->get($base.'?status=returned')->assertOk()->assertSee('No orders have been cancelled or returned.');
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

        // Cancelling puts the two pieces back on the variant bought and the product's total.
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'cancelled'])->assertRedirect();
        $this->assertSame('cancelled', $this->read($store, fn () => Order::find($orderId)->status));
        $this->assertSame([7, 7], $this->stock($store, $productId));

        // Cancelled is final, and stock is not restored twice.
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'cancelled'])->assertSessionHasErrors('status');
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'confirmed'])->assertSessionHasErrors('status');
        $this->assertSame([7, 7], $this->stock($store, $productId));
        $this->get($base.'/'.$orderId)->assertOk()->assertSee('Cancelled orders stay as they are.')->assertDontSee('Update status');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($base)->assertForbidden();
        $this->patch($base.'/'.$orderId.'/status', ['status' => 'confirmed'])->assertForbidden();
    }

    public function test_cancelling_restocks_each_variant_bought_and_the_desk_shows_variant_and_sku(): void
    {
        $store = $this->store('ops-variants');
        ['product' => $productId, 'orders' => $orders] = $this->read($store, function (): array {
            $product = SiteProduct::create([
                'slug' => 'chanderi-saree', 'name' => 'Chanderi saree', 'description' => 'Saree', 'price_minor' => 185000,
                'currency' => 'INR', 'stock_quantity' => 5, 'status' => 'published',
            ]);
            SiteProductOption::create(['product_id' => $product->id, 'name' => 'Colour', 'position' => 0, 'values' => [['label' => 'Indigo'], ['label' => 'Rust']]]);
            SiteProductOption::create(['product_id' => $product->id, 'name' => 'Size', 'position' => 1, 'values' => [['label' => 'S'], ['label' => 'M']]]);
            $variants = [];
            // Rust / M is switched off: its stock is not part of the product's total.
            foreach (['Indigo / M' => [1, true], 'Rust / S' => [4, true], 'Rust / M' => [6, false]] as $title => [$stock, $active]) {
                [$colour, $size] = explode(' / ', $title);
                $variants[$title] = SiteProductVariant::create([
                    'product_id' => $product->id, 'title' => $title, 'option_values' => ['Colour' => $colour, 'Size' => $size],
                    'sku' => 'VK-'.strtoupper(substr($colour, 0, 3)).'-'.$size, 'stock_quantity' => $stock, 'is_active' => $active,
                ]);
            }
            $customer = Customer::create(['name' => 'Priya Nair', 'email' => 'priya@example.test', 'password' => 'not-used-here']);
            $orders = [];
            foreach (['ORD-VAR00001' => Order::STATUS_CONFIRMED, 'ORD-VAR00002' => Order::STATUS_DELIVERED] as $number => $status) {
                $order = Order::create([
                    'order_number' => $number, 'customer_id' => $customer->id, 'status' => $status, 'payment_status' => Order::PAYMENT_PAID,
                    'payment_method' => 'mock_gateway', 'subtotal_minor' => 185000 * 5, 'total_minor' => 185000 * 5, 'currency' => 'INR',
                    'shipping_name' => 'Priya Nair', 'shipping_city' => 'Bengaluru',
                ]);
                $lines = ['Indigo / M' => 2, 'Rust / S' => 1, 'Rust / M' => 1, 'Rust / L' => 1];
                foreach ($lines as $title => $quantity) {
                    [$colour, $size] = explode(' / ', $title);
                    OrderItem::create([
                        'order_id' => $order->id, 'product_id' => $product->id,
                        // Rust / L was deleted after the order: its line keeps only the snapshot.
                        'variant_id' => $variants[$title]->id ?? null, 'product_name' => 'Chanderi saree', 'variant_title' => $title,
                        'sku' => 'VK-'.strtoupper(substr($colour, 0, 3)).'-'.$size,
                        'quantity' => $quantity, 'unit_price_minor' => 185000, 'line_total_minor' => 185000 * $quantity,
                    ]);
                }
                $order->addStatusEntry($status, null);
                $orders[$number] = $order->id;
            }

            return ['product' => $product->id, 'orders' => $orders];
        });
        $base = 'http://127.0.0.1/sites/'.$store->id.'/orders';
        $this->actingAs($this->owner);

        $this->get($base)->assertOk()->assertSee('Chanderi saree, Indigo / M')->assertSee('5 items');
        $this->get($base.'/'.$orders['ORD-VAR00001'])->assertOk()
            ->assertSeeInOrder(['Chanderi saree', 'Indigo / M · SKU VK-IND-M', '2 × ₹1,850', 'Rust / S · SKU VK-RUS-S', 'Rust / L · SKU VK-RUS-L']);

        // Cancelling: each variant gets its own pieces back (switched-off ones too); the total
        // counts active variants; the deleted variant's line is skipped.
        $this->patch($base.'/'.$orders['ORD-VAR00001'].'/status', ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame([8, 3, 5, 7], $this->stock($store, $productId));

        // Returned orders do not restock: the owner checks the pieces and updates stock by hand.
        $this->patch($base.'/'.$orders['ORD-VAR00002'].'/status', ['status' => 'returned'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->read($store, fn () => Order::find($orders['ORD-VAR00002'])->status));
        $this->assertSame([8, 3, 5, 7], $this->stock($store, $productId));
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

        $this->get($url)->assertOk()->assertSee('PhonePe')->assertSee('Not set up');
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
            ->assertSee('100 products')->assertSee('2 GB')->assertSee('<span class="num">2</span> features', false)->assertSee('Nobody has it')->assertDontSee('1073741824');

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
            ->assertSee('Fix 2 fields, then save again.');

        $this->post(route('platform.plans.store'), $payload)->assertSessionHasErrors([
            'code' => 'Version 2 of store-starter already exists for online stores. Edit that plan instead, or choose another code.',
        ]);
    }

    public function test_a_plan_is_priced_in_rupees_and_dollars_and_its_edit_form_shows_what_it_has(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $form = [
            'code' => 'store-starter', 'name' => 'Store Starter', 'category' => 'ecommerce', 'version' => 1, 'active' => 1,
            'amounts' => ['INR' => ['monthly' => '499.50', 'annual' => '₹4,990'], 'USD' => ['monthly' => '$9', 'annual' => '0']],
            'features' => array_map(static fn (string $key): array => ['key' => $key, 'enabled' => $key === 'products.count' ? 1 : 0, 'limit' => $key === 'products.count' ? 100 : null], FeatureCatalog::KEYS),
        ];
        $url = route('platform.plans.store');
        $ask = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'code,category,version,amounts,amounts.INR,amounts.INR.monthly'];
        $this->postJson($url, $form, $ask)->assertNoContent();
        $this->assertSame(0, BillingPlan::query()->count());

        $this->post($url, $form)->assertSessionHasNoErrors()->assertRedirectToRoute('platform.plans.index');
        $plan = BillingPlan::query()->with(['prices', 'features'])->sole();
        $this->assertSame([49950, 499000, 900, 0], [$plan->priceFor('INR', 'monthly'), $plan->priceFor('INR', 'annual'), $plan->priceFor('USD', 'monthly'), $plan->priceFor('USD', 'annual')]);

        $this->postJson($url, $form, $ask)->assertUnprocessable()->assertJsonPath('errors.code.0', 'Version 1 of store-starter already exists for online stores. Edit that plan instead, or choose another code.');
        $this->put(route('platform.plans.update', $plan->id), ['amounts' => ['INR' => ['monthly' => '4,99', 'annual' => ''], 'USD' => ['monthly' => '9', 'annual' => '90']]] + $form)
            ->assertSessionHasErrors(['amounts.INR.monthly' => 'Write an amount like 499 or 499.50.', 'amounts.INR.annual' => 'Write the price for a year in rupees, or 0 for free.']);
        session()->flush();
        $this->actingAs(User::query()->where('role', 'super_admin')->firstOrFail());
        $this->get(route('platform.plans.edit', $plan->id))->assertOk()
            ->assertSee('value="Store Starter"', false)->assertSee('value="499.50"', false)->assertSee('value="4990"', false)->assertSee('Edit Store Starter');
        $this->assertSame(1, BillingPlan::query()->count());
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
            // A product without options sells one "Default" variant that carries its stock.
            $variant = SiteProductVariant::query()->firstOrCreate(['product_id' => $product->id], [
                'title' => 'Default', 'stock_quantity' => $stock, 'position' => 0,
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
                'order_id' => $order->id, 'product_id' => $product->id, 'variant_id' => $variant->id, 'product_name' => $product->name,
                'quantity' => $quantity, 'unit_price_minor' => 145000, 'line_total_minor' => 145000 * $quantity,
            ]);
            $order->addStatusEntry(Order::STATUS_PENDING, 'Order placed');

            return ['order' => $order->id, 'product' => $product->id];
        });
    }

    /** @return list<int> the product's total, then each variant's stock in id order */
    private function stock(Tenant $store, int $productId): array
    {
        return $this->read($store, fn (): array => [
            (int) SiteProduct::find($productId)->stock_quantity,
            ...SiteProductVariant::where('product_id', $productId)->orderBy('id')->pluck('stock_quantity')->map(fn ($stock): int => (int) $stock)->all(),
        ]);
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

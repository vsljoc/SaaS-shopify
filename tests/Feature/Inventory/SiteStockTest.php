<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\SyncInventoryChannel;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\Inventory\Order as InventoryOrder;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Platform\ToolCatalog;
use App\Repositories\SiteProductRepository;
use App\Repositories\StockChangeRepository;
use App\Repositories\StoreOrderRepository;
use App\Repositories\VariantPriceRepository;
use App\Repositories\VariantStockRepository;
use App\Services\CheckoutService;
use App\Services\Inventory\Channels;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\PriceRule;
use App\Services\Inventory\Prices;
use App\Services\Inventory\ReorderReport;
use App\Services\Inventory\SalesReport;
use App\Services\Inventory\StockBook;
use App\Services\Inventory\StoreHistory;
use App\Services\ToolSwitches;
use App\Support\TenantScope;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Real stores that sell from the shared stock: orders, cancellations, edits, crashes and two runs at once.
 * Runs against a disposable PostgreSQL schema (set PROVISIONING_TEST_DATABASE).
 */
final class SiteStockTest extends TestCase
{
    /** @var list<string> made once for all tests of this class: building a store takes long */
    private static array $schemas = [];

    /** @var array<string, string> name => site id */
    private static array $stores = [];

    private static int $ownerId;

    private User $owner;

    private object $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        if (self::$schemas === []) {
            $schema = 'inventory_test_'.bin2hex(random_bytes(12));
            DB::statement('create schema '.$schema);
            self::$schemas[] = $schema;
            DB::statement('set search_path to '.$schema);
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
            self::$ownerId = User::factory()->create(['role' => 'customer_owner', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001'])->id;
        }
        DB::statement('set search_path to '.self::$schemas[0]);
        $this->owner = User::query()->findOrFail(self::$ownerId);
        // Every test starts with no inventory and empty, live stores.
        DB::statement('truncate inv_price_changes, inv_purchase_lines, inv_purchases, inv_suppliers, inv_line_parts, inv_item_parts, inv_place_stock, inv_places, inv_settings, inv_absorbed, inv_order_lines, inv_orders, inv_movements, inv_listings, inv_channels, inv_items, jobs, failed_jobs');
        DB::table('tenants')->update(['status' => 'active']);
        foreach (self::$stores as $id) {
            TenantScope::run(Tenant::query()->findOrFail($id), fn () => DB::connection('tenant')->statement('truncate site_products, carts, orders, customers, stock_changes cascade'));
        }
        $this->workspace = DB::table('workspaces')->where('owner_id', $this->owner->id)->orderBy('created_at')->orderBy('id')->first() ?? (object) ['id' => null];
        app(ToolSwitches::class)->save(ToolCatalog::keys(), ToolCatalog::keys(), $this->owner->id);
        app()->forgetScopedInstances();
        Queue::fake([SyncInventoryChannel::class]);
    }

    protected function tearDown(): void
    {
        if (self::$schemas !== []) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$schemas !== []) {
            $db = new \PDO('pgsql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'));
            foreach (array_reverse(self::$schemas) as $schema) {
                $db->exec('drop schema if exists '.$schema.' cascade');
            }
            [self::$schemas, self::$stores] = [[], []];
        }
        parent::tearDownAfterClass();
    }

    private function store(string $name): Tenant
    {
        if (! isset(self::$stores[$name])) {
            $site = app(TenantServiceInterface::class)->createTenant($this->owner, ['store_name' => $name, 'domain' => Str::slug($name).'-inv'], 'ecommerce');
            self::$schemas[] = $site->schema_name;
            (new ProvisionTenant($site->id))->handle();
            self::$stores[$name] = (string) $site->id;
            TenantScope::run(Tenant::query()->findOrFail($site->id), fn () => SiteProduct::query()->delete());
        }
        $site = Tenant::query()->findOrFail(self::$stores[$name]);
        $this->workspace = $this->workspace->id !== null ? $this->workspace : DB::table('workspaces')->where('id', $site->workspace_id)->first();

        return $site;
    }

    /** @param array<string, int> $stock SKU => pieces; more than one makes a product with sizes */
    private function product(Tenant $site, string $name, array $stock, int $price = 50000): SiteProduct
    {
        return TenantScope::run($site, function () use ($name, $stock, $price): SiteProduct {
            $product = SiteProduct::create(['slug' => Str::slug($name), 'name' => $name, 'description' => 'x', 'price_minor' => $price, 'currency' => 'INR', 'stock_quantity' => array_sum($stock), 'status' => 'published']);
            foreach (array_keys($stock) as $i => $sku) {
                SiteProductVariant::create(['product_id' => $product->id, 'title' => count($stock) === 1 ? 'Default' : 'Size '.$i, ...(count($stock) === 1 ? [] : ['option_values' => ['Size' => (string) $i]]),
                    'sku' => $sku, 'stock_quantity' => $stock[$sku], 'position' => $i]);
            }

            return $product;
        });
    }

    private function inStore(Tenant $site, string $sku): int
    {
        return TenantScope::run($site, fn () => (int) SiteProductVariant::query()->where('sku', $sku)->sole()->stock_quantity);
    }

    /** What shoppers pay: product price, and the price of each variant that differs. */
    private function pricesIn(Tenant $site, string $name): array
    {
        return TenantScope::run($site, function () use ($name): array {
            $product = SiteProduct::query()->where('name', $name)->sole();

            return [$product->price_minor, $product->compare_at_minor, SiteProductVariant::query()->where('product_id', $product->id)->orderBy('id')->pluck('price_minor', 'sku')->all()];
        });
    }

    private function price(Tenant $site, string $sku, int $minor): void
    {
        TenantScope::run($site, fn () => SiteProductVariant::query()->where('sku', $sku)->update(['price_minor' => $minor]));
    }

    /** Runs the store's job now, whether or not something waits. */
    private function runs(Channel $channel): Channel
    {
        app()->forgetScopedInstances();
        $this->assertTrue(app(ChannelSync::class)->run($channel->id));

        return $channel->refresh();
    }

    public function test_prices_go_to_the_store_and_what_is_changed_there_counts(): void
    {
        $store = $this->store('Varnam');
        $this->product($store, 'Kurta', ['KUR-S' => 5, 'KUR-M' => 7]);
        $this->product($store, 'Mug', ['MUG' => 10], 25000);
        TenantScope::run($store, fn () => SiteProduct::query()->where('name', 'Kurta')->update(['compare_at_minor' => 60000]));
        $channel = $this->connect($store);
        $this->work();
        $book = app(PriceBook::class);
        $prices = app(Prices::class);
        $this->assertSame([50000, 50000, 25000], [$this->item('KUR-S')->price_minor, $this->item('KUR-M')->price_minor, $this->item('MUG')->price_minor]);

        // Nothing reaches the store before the seller started.
        $book->set($this->item('KUR-S'), 52000);
        $this->runs($channel);
        $this->assertSame([50000, 60000, ['KUR-S' => null, 'KUR-M' => null]], $this->pricesIn($store, 'Kurta'));
        $prices->saveRule($channel, new PriceRule);
        $prices->look($channel);
        $this->assertSame(['KUR-S'], $prices->differences($channel)->pluck('sku')->all());
        $prices->start($channel, $prices->mark($prices->differences($channel)));
        $this->runs($channel);
        $this->assertNull($channel->refresh()->price_error);
        $this->assertSame([50000, 60000, ['KUR-S' => 52000, 'KUR-M' => null]], $this->pricesIn($store, 'Kurta'));

        // Both sizes cost the same again: one price at the product. A crossed-out price that is not higher goes.
        $book->set($this->item('KUR-S'), 61000);
        $book->set($this->item('KUR-M'), 61000);
        $this->runs($channel);
        $this->assertSame([61000, null, ['KUR-S' => null, 'KUR-M' => null]], $this->pricesIn($store, 'Kurta'));

        // Somebody changes a price in the store: it is the price here from now on.
        $this->price($store, 'MUG', 27000);
        $this->runs($channel);
        $this->assertSame([27000, null], [$this->item('MUG')->price_minor, Listing::query()->where('sku', 'MUG')->sole()->own_price_minor]);
        $this->runs($channel);
        $this->assertSame(['MUG' => 27000], $this->pricesIn($store, 'Mug')[2], 'and it is not sent back and forth');

        // With a rule of its own the store keeps that price for itself.
        $prices->saveRule($channel->refresh(), new PriceRule(10.0));
        $prices->look($channel);
        $prices->agreeAll($channel, $prices->mark($prices->held($channel, $prices->agreeable())));
        $prices->start($channel, $prices->mark($prices->differences($channel)));
        $this->runs($channel);
        $this->assertSame([67100, 29700], [$this->pricesIn($store, 'Kurta')[0], $this->pricesIn($store, 'Mug')[0]]);
        TenantScope::run($store, fn () => SiteProduct::query()->where('name', 'Mug')->update(['price_minor' => 24000]));
        $this->runs($channel);
        $this->assertSame([27000, 24000, 24000], [$this->item('MUG')->price_minor, Listing::query()->where('sku', 'MUG')->sole()->own_price_minor, $this->pricesIn($store, 'Mug')[0]]);

        // Changed there a moment before we write: theirs wins, and the next look takes it over.
        $variant = TenantScope::run($store, fn () => (int) SiteProductVariant::query()->where('sku', 'KUR-S')->sole()->id);
        $this->assertSame([], TenantScope::run($store, fn () => DB::connection('tenant')->transaction(fn () => app(VariantPriceRepository::class)->set([$variant => ['to' => 1000, 'was' => 50000]]))));
        $this->assertSame(67100, $this->pricesIn($store, 'Kurta')[0]);
        $this->assertSame(['here', 'sent', 'there'], DB::table('inv_price_changes')->distinct()->orderBy('what')->pluck('what')->all());
    }

    private function item(string $sku): Item
    {
        return Item::query()->where('sku', $sku)->sole();
    }

    /** @param array<string, int> $lines SKU => pieces */
    private function buy(Tenant $site, array $lines): Order
    {
        return TenantScope::run($site, function () use ($lines): Order {
            $customer = Customer::query()->first() ?? Customer::create(['name' => 'Arjun Rao', 'email' => 'arjun@example.test', 'password' => 'correct-horse-9']);
            $cart = Cart::query()->firstOrCreate(['customer_id' => $customer->id]);
            foreach ($lines as $sku => $quantity) {
                $variant = SiteProductVariant::query()->where('sku', $sku)->sole();
                CartItem::create(['cart_id' => $cart->id, 'product_id' => $variant->product_id, 'variant_id' => $variant->id, 'quantity' => $quantity, 'unit_price_minor' => 50000]);
            }

            return app(CheckoutService::class)->placeOrder($customer, $cart->fresh(), ['shipping_name' => 'Arjun Rao', 'shipping_phone' => '+91 98201 44617', 'shipping_address' => '12 MG Road', 'shipping_city' => 'Pune', 'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001', 'payment_method' => 'cod']);
        });
    }

    private function connect(Tenant $site): Channel
    {
        app()->forgetScopedInstances();

        return app(Channels::class)->connectStore($this->owner, $this->workspace, (string) $site->id);
    }

    /** Runs every waiting job as the workers would, until nothing is left. */
    private function work(): void
    {
        for ($round = 0; $round < 5; $round++) {
            $waiting = Channel::query()->connected()->whereNotNull('queued_at')->pluck('id');
            if ($waiting->isEmpty()) {
                return;
            }
            foreach ($waiting as $id) {
                app()->forgetScopedInstances();
                $this->assertTrue(app(ChannelSync::class)->run($id));
            }
        }
        $this->fail('The stores never came to rest.');
    }

    private function assertInStep(): void
    {
        foreach (Channel::query()->connected()->where('status', Channel::ACTIVE)->get() as $channel) {
            $this->assertNull($channel->last_error);
            $site = Tenant::query()->find($channel->tenant_id);
            foreach ($channel->listings()->live()->whereNotNull('item_id')->with('item')->get() as $listing) {
                $this->assertSame($listing->item->available(), $listing->quantity, $listing->sku);
                $this->assertSame($listing->item->available(), $this->inStore($site, $listing->sku), $listing->sku.' in '.$channel->name);
            }
            TenantScope::run($site, function (): void {
                $this->assertSame(0, DB::connection('tenant')->table('stock_changes')->whereNull('taken_at')->count());
                foreach (SiteProduct::query()->get() as $product) {
                    $this->assertSame((int) SiteProductVariant::query()->where('product_id', $product->id)->sum('stock_quantity'), (int) $product->stock_quantity, $product->name);
                }
            });
        }
        $this->assertSame(0, DB::table('inv_absorbed')->count());
        foreach (Item::query()->get() as $item) {
            $this->assertSame($item->on_hand, (int) Movement::query()->where('item_id', $item->id)->sum('quantity'), $item->sku);
        }
    }

    public function test_a_store_connects_and_its_sales_cancellations_and_edits_change_the_shared_stock(): void
    {
        $store = $this->store('Varnam');
        $kurta = $this->product($store, 'Kurta', ['KUR-S' => 5, 'KUR-M' => 7]);
        $this->product($store, 'Mug', ['MUG' => 10], 25000);
        // A sale from before the connection is already in the store's number.
        $this->buy($store, ['MUG' => 1]);
        $channel = $this->connect($store);
        $this->work();
        $this->assertSame(['active', 'Varnam'], [$channel->status, $channel->name]);
        $this->assertEqualsCanonicalizing([['KUR-S', 'Kurta · Size 0', 5], ['KUR-M', 'Kurta · Size 1', 7], ['MUG', 'Mug', 9]], Item::query()->get()->map(fn ($i) => [$i->sku, $i->name, $i->on_hand])->all());
        $this->assertInStep();

        $order = $this->buy($store, ['KUR-S' => 2, 'MUG' => 1]);
        Queue::assertPushed(SyncInventoryChannel::class, fn ($job) => $job->channelId === $channel->id && $job->connection === 'provisioning');
        $this->work();
        $this->assertSame([3, 8], [$this->item('KUR-S')->on_hand, $this->item('MUG')->on_hand]);
        $saved = InventoryOrder::query()->where('counted', true)->sole();
        $this->assertSame(1, InventoryOrder::query()->where('counted', false)->count()); // the one from before, for the reports
        $this->assertSame([$order->order_number, 150000, true, 2], [$saved->number, $saved->total_minor, $saved->counted, $saved->lines()->count()]);
        $this->assertSame(['quantity' => -2, 'unit_price_minor' => 50000], Movement::query()->where(['kind' => 'sale', 'item_id' => $this->item('KUR-S')->id])->sole()->only(['quantity', 'unit_price_minor']));

        app(StoreOrderRepository::class)->withLockedOrder($store, $order->id, fn (Order $o) => app(StoreOrderRepository::class)->restock($o));
        $this->work();
        $this->assertSame([5, 9, 'cancelled'], [$this->item('KUR-S')->on_hand, $this->item('MUG')->on_hand, $saved->refresh()->status]);

        // The owner edits the product in the store: more of one size.
        $this->actingAs($this->owner);
        $rows = TenantScope::run($store, fn () => SiteProductVariant::query()->where('product_id', $kurta->id)->orderBy('position')->get());
        $variant = fn (SiteProductVariant $v, int $stock): array => ['id' => $v->id, 'values' => $v->option_values, 'sku' => $v->sku, 'price_minor' => null, 'stock' => $stock, 'stock_was' => (int) $v->stock_quantity, 'active' => true, 'media_id' => null];
        $save = fn (array $variants, array $sizes) => app(SiteProductRepository::class)->save($store, $kurta->id, ['name' => 'Kurta', 'description' => 'x', 'price_minor' => 50000, 'status' => 'published', 'images' => [],
            'options' => [['name' => 'Size', 'values' => array_map(fn ($s) => ['label' => $s], $sizes)]], 'variants' => $variants]);
        $save([$variant($rows[0], 5), $variant($rows[1], 20)], ['0', '1']);
        $this->work();
        $this->assertSame(20, $this->item('KUR-M')->on_hand);
        $edit = Movement::query()->where('kind', 'store_edit')->sole();
        $this->assertSame([13, $this->owner->id], [$edit->quantity, $edit->user_id]);

        // One size goes, another is new.
        $new = ['id' => null, 'values' => ['Size' => 'XL'], 'sku' => 'KUR-XL', 'price_minor' => null, 'stock' => 4, 'stock_was' => null, 'active' => true, 'media_id' => null];
        $save([$variant(TenantScope::run($store, fn () => $rows[0]->refresh()), 5), $new], ['0', 'XL']);
        $this->work();
        $this->assertSame(4, $this->item('KUR-XL')->on_hand);
        $this->assertNotNull(Listing::query()->where('sku', 'KUR-M')->sole()->gone_at);
        $this->assertSame(20, $this->item('KUR-M')->on_hand, 'the pieces are still there');
        $this->assertInStep();
    }

    public function test_older_orders_and_returns_of_a_store_count_for_the_reports_and_never_for_the_stock(): void
    {
        $store = $this->store('Varnam');
        $this->product($store, 'Mug', ['MUG' => 50], 25000);
        $orders = app(StoreOrderRepository::class);
        $state = fn (Order $order, string $status) => $orders->withLockedOrder($store, $order->id, fn (Order $o) => $orders->setStatus($o, $status, null, 'Test'));
        $first = $this->buy($store, ['MUG' => 3]);
        $state($this->buy($store, ['MUG' => 2]), Order::STATUS_RETURNED);
        $cancelled = $this->buy($store, ['MUG' => 1]);
        $orders->withLockedOrder($store, $cancelled->id, fn (Order $o) => $orders->restock($o));
        $state($cancelled, Order::STATUS_CANCELLED);

        $channel = $this->connect($store);
        $this->work();
        $sales = function (): array {
            $t = (new SalesReport(app(StockBook::class), $this->workspace->id, '30d', null, 'INR'))->overview()['totals'];

            return [$t->pieces, $t->value, $t->back, $t->undone, $t->orders];
        };
        $this->assertSame([3, 150000, 2, 1, 1], $sales());
        $this->assertSame([45, 0], [$this->item('MUG')->on_hand, InventoryOrder::query()->where('counted', true)->count()]);
        $this->assertSame([$this->item('MUG')->id], InventoryOrder::query()->first()->lines()->pluck('item_id')->unique()->values()->all());
        $this->assertInStep();

        // A new sale comes once, by the usual way, also when the old orders are read again.
        $this->buy($store, ['MUG' => 4]);
        $this->work();
        $this->assertSame([7, 350000, 2, 1, 2], $sales());
        $channel->refresh();
        StoreHistory::forget($channel);
        $channel->save();
        $this->assertTrue(app(ChannelSync::class)->run($channel->id));
        $this->assertSame([7, 350000, 2, 1, 2], $sales());
        $this->assertSame([41, true], [$this->item('MUG')->on_hand, $channel->refresh()->setting('history')]);

        // Sent back in the store: no sale any more, and the seller decides about the pieces.
        $state($first, Order::STATUS_SHIPPED);
        $this->assertTrue(app(ChannelSync::class)->run($channel->id));
        $this->assertSame(1, InventoryOrder::query()->where('status', InventoryOrder::SHIPPED)->count());
        $state($first, Order::STATUS_RETURNED);
        $this->assertTrue(app(ChannelSync::class)->run($channel->id));
        $this->assertSame([4, 200000, 5, 1, 1], $sales());
        $this->assertSame(41, $this->item('MUG')->on_hand);

        // Sold during a pause: part of the store's number when it goes on, and still a sale.
        app(Channels::class)->pause($channel->refresh());
        $this->buy($store, ['MUG' => 5]);
        app(Channels::class)->start($channel->refresh(), Channels::THEIRS, $this->owner);
        $this->work();
        $this->assertSame([9, 450000, 5, 1, 2], $sales());
        $this->assertSame(36, $this->item('MUG')->on_hand);

        // Disconnected and connected again: nothing twice.
        app(Channels::class)->disconnect($channel->refresh());
        $this->connect($store);
        $this->work();
        $this->assertSame([9, 450000, 5, 1, 2], $sales());
        $this->assertInStep();

        // Every question of the reports, asked to PostgreSQL.
        $this->item('MUG')->update(['cost_minor' => 10000]);
        foreach (array_keys(SalesReport::PERIODS) as $period) {
            $report = new SalesReport(app(StockBook::class), $this->workspace->id, $period, null, 'INR');
            $this->assertSame([9, 450000], [array_sum(array_column($report->overview()['days'], 'pieces')), array_sum(array_column($report->overview()['days'], 'value'))], $period);
            foreach (array_keys(SalesReport::SORTS) as $sort) {
                $this->assertSame([9, 360000, 5], [$report->products($sort)->items()[0]->pieces, $report->products($sort)->items()[0]->profit, $report->products($sort)->items()[0]->back], $sort);
            }
            $this->assertSame(9, array_sum(array_map(static fn (object $row): int => $row->pieces, iterator_to_array($report->lines(), false))));
        }
        $plan = app(ReorderReport::class);
        $this->assertSame(['unknown', 9], [$plan->rows($this->workspace->id)->sole()->state, $plan->rows($this->workspace->id)->sole()->sold]);
        $this->assertSame(0, $plan->due($this->workspace->id));
        $this->assertCount(1, $plan->lastSold($this->workspace->id, [$this->item('MUG')->id]));
        $plan->save($this->workspace->id, 5, 20);
        $plan->save($this->workspace->id, 6, 20);
        $this->assertSame(['lead_days' => 6, 'cover_days' => 20], $plan->settings($this->workspace->id));
        // Three weeks later, with the stock of all those days in the history.
        $this->travel(20)->days();
        $row = $plan->rows($this->workspace->id)->sole();
        $this->assertEqualsWithDelta(9 / 21, $row->a_day, 1e-9);
        $this->assertSame(['enough', 84], [$row->state, $row->lasts]);
        $this->travelBack();
    }

    public function test_two_stores_sell_from_one_stock(): void
    {
        $first = $this->store('Varnam');
        $second = $this->store('Kora');
        $this->product($first, 'Mug', ['MUG' => 10]);
        $this->product($second, 'Blue mug', ['mug' => 3]);
        $this->product($second, 'Vase', ['VASE' => 2]);
        $this->connect($first);
        $channel = $this->connect($second);
        $this->work();
        $this->assertSame('review', $channel->refresh()->status);
        $this->assertSame([10, 3], [$this->inStore($first, 'MUG'), $this->inStore($second, 'mug')], 'nothing is sent before the start');
        // It sells one while the owner compares: the number at the start counts.
        $this->buy($second, ['mug' => 1]);
        app()->forgetScopedInstances();
        app(Channels::class)->start($channel->refresh(), Channels::OURS, $this->owner);
        $this->work();
        $this->assertSame([10, 10, 10], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG'), $this->inStore($second, 'mug')]);

        $this->buy($first, ['MUG' => 4]);
        $this->work();
        $this->assertSame([6, 6], [$this->item('MUG')->on_hand, $this->inStore($second, 'mug')]);
        $this->buy($second, ['mug' => 6]);
        $this->work();
        $this->assertSame([0, 0], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG')]);
        $this->assertInStep();

        // New stock, a buffer and the archive reach both.
        app()->forgetScopedInstances();
        app(StockBook::class)->move($this->item('MUG')->id, Movement::RECEIVED, 8);
        $this->item('MUG')->update(['buffer' => 3]);
        app(ChannelSync::class)->announce();
        $this->work();
        $this->assertSame([5, 5], [$this->inStore($first, 'MUG'), $this->inStore($second, 'mug')]);
        $this->item('MUG')->update(['archived_at' => now()]);
        app(StockBook::class)->touch($this->item('MUG')->id);
        app(ChannelSync::class)->announce();
        $this->work();
        $this->assertSame([0, 0, 8], [$this->inStore($first, 'MUG'), $this->inStore($second, 'mug'), $this->item('MUG')->on_hand]);
        $this->assertInStep();
    }

    public function test_what_was_sold_while_a_product_was_unlinked_comes_off_when_it_is_linked_again(): void
    {
        $store = $this->store('Varnam');
        $this->product($store, 'Mug', ['MUG' => 10]);
        $this->connect($store);
        $this->work();
        $channels = app(Channels::class);
        $channels->unlink(Listing::query()->sole());
        $this->buy($store, ['MUG' => 2]);
        $kept = $this->buy($store, ['MUG' => 1]);
        app(StoreOrderRepository::class)->withLockedOrder($store, $kept->id, fn (Order $o) => app(StoreOrderRepository::class)->restock($o));
        $this->work();
        $this->assertSame([10, 8, 8], [$this->item('MUG')->on_hand, Listing::query()->sole()->quantity, $this->inStore($store, 'MUG')]);
        $channels->link(Listing::query()->sole(), $this->item('MUG'));
        $this->assertSame([8, 8], [$this->item('MUG')->on_hand, Listing::query()->sole()->quantity]);
        $this->work();
        $this->assertInStep();
        $this->assertSame(8, $this->inStore($store, 'MUG'));
    }

    public function test_starting_with_the_stores_numbers_moves_the_shared_stock(): void
    {
        $first = $this->store('Varnam');
        $second = $this->store('Kora');
        $this->product($first, 'Mug', ['MUG' => 10]);
        $this->product($second, 'Mug', ['MUG' => 3]);
        $this->connect($first);
        $channel = $this->connect($second);
        app()->forgetScopedInstances();
        app(Channels::class)->start($channel, Channels::THEIRS, $this->owner);
        $this->work();
        $this->assertSame([3, 3, 3], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG'), $this->inStore($second, 'MUG')]);
        $this->assertInStep();
    }

    public function test_a_crash_between_the_two_databases_loses_and_doubles_nothing(): void
    {
        $first = $this->store('Varnam');
        $second = $this->store('Kora');
        foreach ([$first, $second] as $store) {
            $this->product($store, 'Mug', ['MUG' => 10]);
            $this->connect($store);
        }
        $this->work();
        $a = Channel::query()->where('tenant_id', $first->id)->sole();
        $b = Channel::query()->where('tenant_id', $second->id)->sole();

        // 1. The sale was taken over, but not ticked off in the store.
        $this->buy($first, ['MUG' => 2]);
        $changes = TenantScope::run($first, fn () => DB::connection('tenant')->table('stock_changes')->whereNull('taken_at')->pluck('id')->all());
        $this->work();
        TenantScope::run($first, fn () => DB::connection('tenant')->table('stock_changes')->whereIn('id', $changes)->update(['taken_at' => null]));
        DB::table('inv_absorbed')->insert(array_map(fn ($id) => ['channel_id' => $a->id, 'change_id' => $id], $changes));
        app(ChannelSync::class)->run($a->id);
        $this->work();
        $this->assertSame(8, $this->item('MUG')->on_hand);
        $this->assertInStep();

        // 2. The correction was made in the store, but we never heard of it.
        $listing = Listing::query()->where('channel_id', $b->id)->sole();
        app(StockBook::class)->move($this->item('MUG')->id, Movement::DAMAGED, -3);
        $correct = fn () => TenantScope::run($second, fn () => DB::connection('tenant')->transaction(fn () => app(VariantStockRepository::class)->correct([(int) $listing->external_id => ['by' => -3, 'last' => $listing->last_sync_id]])));
        $this->assertSame([], $correct());
        $this->assertSame(5, $this->inStore($second, 'MUG'));
        // A second run that knew only the old number is refused.
        $correct();
        $this->assertSame(5, $this->inStore($second, 'MUG'));
        app(ChannelSync::class)->announce();
        $this->work();
        $this->assertSame([5, 5, 5], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG'), $this->inStore($second, 'MUG')]);
        $this->assertInStep();

        // 3. No job ran at all after a sale: the five-minute run finds it.
        $this->buy($second, ['MUG' => 1]);
        Channel::query()->update(['queued_at' => null]);
        $this->assertSame(2, app(ChannelSync::class)->queueDue());
        $this->work();
        $this->assertSame([4, 4], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG')]);
        $this->assertInStep();
    }

    public function test_both_stores_sell_the_last_piece(): void
    {
        $first = $this->store('Varnam');
        $second = $this->store('Kora');
        foreach ([$first, $second] as $store) {
            $this->product($store, 'Mug', ['MUG' => 1]);
            $this->connect($store);
        }
        $this->work();
        $this->buy($first, ['MUG' => 1]);
        $this->buy($second, ['MUG' => 1]);
        $this->work();
        $this->assertSame([-1, 0, 0], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG'), $this->inStore($second, 'MUG')]);
        // One buyer cancels: still nothing to sell. New pieces arrive: they are.
        $order = TenantScope::run($second, fn () => Order::query()->sole());
        app(StoreOrderRepository::class)->withLockedOrder($second, $order->id, fn (Order $o) => app(StoreOrderRepository::class)->restock($o));
        $this->work();
        $this->assertSame([0, 0, 0], [$this->item('MUG')->on_hand, $this->inStore($first, 'MUG'), $this->inStore($second, 'MUG')]);
        $this->assertInStep();
    }

    public function test_a_store_that_closes_stops_and_goes_on_without_losing_sales(): void
    {
        $store = $this->store('Varnam');
        $this->product($store, 'Mug', ['MUG' => 10]);
        $channel = $this->connect($store);
        $this->work();
        $this->buy($store, ['MUG' => 2]);
        DB::table('tenants')->where('id', $store->id)->update(['status' => 'suspended']);
        app(ChannelSync::class)->run($channel->id);
        $this->assertSame('problem', $channel->refresh()->status);
        $this->assertStringContainsString('not live', $channel->last_error);
        $this->assertSame(10, $this->item('MUG')->on_hand);
        DB::table('tenants')->where('id', $store->id)->update(['status' => 'active']);
        app()->forgetScopedInstances();
        app(Channels::class)->readAgain($channel);
        $this->work();
        $this->assertSame([8, 'active'], [$this->item('MUG')->on_hand, $channel->refresh()->status]);
        $this->assertInStep();

        // While the tool is off nothing moves; afterwards everything is counted.
        $all = ToolCatalog::keys();
        app(ToolSwitches::class)->save($all, array_values(array_diff($all, ['inventory'])), $this->owner->id);
        $this->buy($store, ['MUG' => 1]);
        $this->work();
        $this->assertSame(8, $this->item('MUG')->on_hand);
        app(ToolSwitches::class)->save($all, $all, $this->owner->id);
        app()->forgetScopedInstances();
        app(ChannelSync::class)->queueDue();
        $this->work();
        $this->assertSame(7, $this->item('MUG')->on_hand);
        $this->assertInStep();
    }

    public function test_a_store_without_the_new_table_still_sells(): void
    {
        $store = $this->store('Varnam');
        $forget = fn () => (new \ReflectionProperty(StockChangeRepository::class, 'ready'))->setValue(null, []);
        TenantScope::run($store, fn () => Schema::connection('tenant')->rename('stock_changes', 'not_yet'));
        $forget();
        try {
            $this->product($store, 'Mug', ['MUG' => 10]);
            $this->buy($store, ['MUG' => 2]);
            $this->assertSame(8, $this->inStore($store, 'MUG'));
        } finally {
            TenantScope::run($store, fn () => Schema::connection('tenant')->rename('not_yet', 'stock_changes'));
            $forget();
        }
    }

    public function test_the_job_of_a_sale_lands_with_the_central_workers(): void
    {
        $store = $this->store('Varnam');
        $this->product($store, 'Mug', ['MUG' => 10]);
        $this->connect($store);
        $this->work();
        Queue::swap(app('queue')); // Real queues from here on.
        $manager = new \Illuminate\Queue\QueueManager($this->app);
        (new \Illuminate\Queue\QueueServiceProvider($this->app))->registerConnectors($manager);
        Queue::swap($manager);
        $this->app->instance('queue', $manager);
        config(['queue.default' => 'database']);
        $this->buy($store, ['MUG' => 2]);
        // The sale itself, and the notification about the new order.
        $jobs = DB::table('jobs')->pluck('payload')->map(fn (string $p): string => class_basename(json_decode($p, true)['displayName']));
        $this->assertCount(2, $jobs);
        $this->assertContains('TellPeople', $jobs->all());
        $this->assertSame(1, DB::table('jobs')->distinct()->count('queue'));
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'provisioning', '--queue' => DB::table('jobs')->value('queue'), '--stop-when-empty' => true, '--sleep' => 0]), Artisan::output());
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
        $this->assertSame(8, $this->item('MUG')->on_hand);
    }

    public function test_the_owner_connects_a_store_on_the_screens(): void
    {
        $this->withoutVite();
        $store = $this->store('Varnam');
        $this->product($store, 'Mug', ['MUG' => 10]);
        $app = 'http://127.0.0.1';
        $this->actingAs($this->owner)->get($app.'/inventory')->assertOk()->assertSee('Start with one of your stores');
        $this->get($app.'/inventory/channels')->assertOk()->assertSee('Varnam');
        $this->post($app.'/inventory/channels/store', ['site' => $store->id])->assertSessionHasNoErrors()->assertRedirect();
        $channel = Channel::query()->sole();
        $this->get($app.'/inventory/channels/'.$channel->id)->assertOk()->assertSee('Mug')->assertSee('In step');
        $this->post($app.'/inventory/channels/store', ['site' => $store->id])->assertSessionHasErrors('site');
        $this->buy($store, ['MUG' => 1]);
        $this->work();
        $page = $this->get($app.'/inventory/orders')->assertOk()->assertSee('/sites/'.$store->id.'/orders/', false);
        preg_match('#href="([^"]+/orders/\d+)"#', (string) $page->getContent(), $m);
        $this->get($m[1])->assertOk();
        // Somebody else's store cannot be taken.
        $other = User::factory()->create(['role' => 'customer_owner', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001']);
        app(Channels::class)->disconnect($channel);
        $this->actingAs($other)->post($app.'/inventory/channels/store', ['site' => $store->id])->assertStatus(302)->assertSessionHasErrors('site');
        $this->actingAs($this->owner)->post($app.'/inventory/channels/store', ['site' => $store->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Item::query()->count(), 'the same product again, not a second one');
    }
}

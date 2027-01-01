<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Listing;
use App\Models\Inventory\Movement;
use App\Models\User;
use App\Services\Calendar\Webhooks;
use App\Services\Inventory\ChannelSync;
use App\Services\Inventory\MarketplaceApps;
use App\Services\Inventory\StockBook;
use App\Services\ToolSwitches;
use App\View\Composers\AdminShellComposer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\MakesSites;
use Tests\TestCase;

/** The shared stock on SQLite: central tables only, marketplaces answered by Http::fake. */
abstract class InventoryTestCase extends TestCase
{
    use MakesSites;

    protected const NOW = '2027-01-04 06:00:00';

    protected User $owner;

    protected object $workspace;

    protected StockBook $book;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'tenancy.database.central_connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role');
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_11_30_000005_create_billing_foundation.php'))->up();
        (require database_path('migrations/2027_01_13_000001_create_billing_addons.php'))->up();
        Schema::create('workspaces', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('owner_id');
            $t->unsignedBigInteger('account_user_id')->nullable()->unique(); $t->uuid('merged_into')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('workspace_memberships', function (Blueprint $t) {
            $t->id();
            $t->uuid('workspace_id');
            $t->foreignId('user_id');
            $t->string('role');
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });
        (require database_path('migrations/2026_12_07_000001_create_platform_settings_table.php'))->up();
        (require database_path('migrations/2027_01_07_000001_create_inventory_tables.php'))->up();
        (require database_path('migrations/2027_01_09_000001_add_inventory_reorder_settings.php'))->up();
        (require database_path('migrations/2027_01_10_000001_create_inventory_control_tables.php'))->up();
        (require database_path('migrations/2027_01_12_000001_create_inventory_price_tables.php'))->up();
        $this->createSitesTable();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        Queue::fake();
        Http::preventStrayRequests();
        Sleep::fake();
        Webhooks::$resolver = fn (string $host) => $host === 'inside.example.com' ? ['10.0.0.5'] : ['93.184.216.34'];

        $this->owner = $this->user('Asha', 'asha@example.test');
        $this->workspace = $this->workspaceFor($this->owner, 'Asha Crafts');
        $this->switches([]);
        $this->book = app(StockBook::class);

        View::share('errors', new ViewErrorBag);
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Webhooks::$resolver = null;
        parent::tearDown();
    }

    /** Everything on except these tools. */
    protected function switches(array $off): void
    {
        DB::table('platform_settings')->where('key', 'tools')->delete();
        app()->forgetScopedInstances();
        $all = \App\Platform\ToolCatalog::keys();
        app(ToolSwitches::class)->save($all, array_values(array_diff($all, $off)), $this->owner->id);
        app()->forgetScopedInstances();
        $this->book = app(StockBook::class);
    }

    protected function user(string $name, string $email, string $role = 'customer_owner'): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => $role]);
        $user->forceFill(['email_verified_at' => now(), 'role' => $role])->save();

        return $user;
    }

    protected function workspaceFor(User $owner, string $name): object
    {
        $id = (string) Str::uuid();
        DB::table('workspaces')->insert(['id' => $id, 'owner_id' => $owner->id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $this->member($owner, $id, 'owner');

        return DB::table('workspaces')->where('id', $id)->first();
    }

    protected function member(User $user, string $workspaceId, string $role): void
    {
        DB::table('workspace_memberships')->insert(['workspace_id' => $workspaceId, 'user_id' => $user->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function item(string $sku, int $onHand, array $over = []): Item
    {
        return $this->book->create($this->workspace->id, $over + ['sku' => $sku, 'name' => 'Product '.$sku], $onHand);
    }

    protected function channel(string $kind, array $over = []): Channel
    {
        return Channel::create($over + ['workspace_id' => $this->workspace->id, 'kind' => $kind, 'name' => ucfirst($kind), 'status' => Channel::ACTIVE, 'counting_from' => now()->subDay(),
            'orders_checked_at' => null, 'listings_read_at' => now()->subHours(2), 'credentials' => $this->keys($kind), 'settings' => $this->settings($kind)]);
    }

    protected function listing(Channel $channel, string $sku, ?Item $item, ?int $quantity, array $over = []): Listing
    {
        return Listing::create($over + ['workspace_id' => $channel->workspace_id, 'channel_id' => $channel->id, 'item_id' => $item?->id, 'external_id' => $sku, 'sku' => $sku, 'title' => 'Listing '.$sku, 'quantity' => $quantity]);
    }

    protected function order(string $id, array $lines, string $status = 'open', ?string $at = null): array
    {
        return ['id' => $id, 'number' => $id, 'status' => $status, 'currency' => 'INR', 'ordered_at' => CarbonImmutable::parse($at ?? self::NOW, 'UTC'),
            'lines' => array_map(static fn (array $l, int $i): array => $l + ['id' => $id.'-'.$i, 'title' => $l['sku'], 'price_minor' => 50000], $lines, array_keys($lines))];
    }

    protected function sync(Channel $channel): Channel
    {
        app()->forgetScopedInstances();
        $this->assertTrue(app(ChannelSync::class)->run($channel->id));

        return $channel->refresh();
    }

    /** The history always adds up to the stock. */
    protected function assertHistoryAddsUp(): void
    {
        foreach (Item::query()->get() as $item) {
            $this->assertSame($item->on_hand, (int) Movement::query()->where('item_id', $item->id)->sum('quantity'), $item->sku);
            $this->assertSame($item->on_hand, (int) Movement::query()->where('item_id', $item->id)->orderByDesc('id')->value('balance'), $item->sku);
        }
    }

    protected function keys(string $kind): array
    {
        return match ($kind) {
            'amazon' => ['store' => 'IN', 'seller_id' => 'A1TESTSELLER', 'client_id' => 'lwa-id', 'client_secret' => 'lwa-secret', 'refresh_token' => 'lwa-refresh'],
            'flipkart' => ['client_id' => 'fk-id', 'client_secret' => 'fk-secret'],
            'shopify' => ['shop' => 'asha.myshopify.com', 'client_id' => 'sh-id', 'client_secret' => 'sh-secret'],
            'woocommerce' => ['url' => 'https://shop.example.com', 'client_id' => 'ck_test', 'client_secret' => 'cs_test'],
            'ebay', 'etsy' => ['refresh_token' => $kind.'-refresh'],
            'walmart' => ['refresh_token' => 'walmart-refresh', 'seller_id' => '10001'],
            default => [],
        };
    }

    private function settings(string $kind): array
    {
        return match ($kind) {
            'shopify' => ['account' => 'asha.myshopify.com', 'location_id' => 'gid://shopify/Location/1', 'location_name' => 'Pune', 'currency' => 'INR'],
            'etsy' => ['account' => '77', 'currency' => 'USD'],
            'walmart' => ['account' => '10001', 'location_id' => 'W1', 'location_name' => 'Dallas', 'currency' => 'USD'],
            default => ['account' => $kind.'-1'],
        };
    }

    /** Our own app at a marketplace where sellers sign in. */
    protected function marketplaceApp(string $kind, bool $open = true): void
    {
        $keys = ['client_id' => $kind.'-app-id', 'client_secret' => $kind.'AppSecret', 'ru_name' => 'Studio-Studio-run'];
        app(MarketplaceApps::class)->save($kind, array_intersect_key($keys, MarketplaceApps::FIELDS[$kind]), $open, $this->owner->id);
    }
}

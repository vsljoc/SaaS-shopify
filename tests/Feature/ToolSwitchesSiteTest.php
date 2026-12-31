<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Models\HotelBooking;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Platform\ToolCatalog;
use App\Services\HotelBookingService;
use App\Services\SitePageService;
use App\Services\ToolSwitches;
use App\Support\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;
use Throwable;

/**
 * Tools switched off by the platform owner, on real sites: menus, screens, stores and hotels. Runs against a
 * disposable PostgreSQL schema (set PROVISIONING_TEST_DATABASE).
 */
final class ToolSwitchesSiteTest extends TestCase
{
    private const APP = 'http://127.0.0.1';

    private array $schemas = [];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'tools_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config(['ai_widget.enabled' => true]);
        $this->withoutVite();
        $this->owner = User::factory()->create(['role' => 'admin', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001']);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function site(string $name, string $kind, ?string $template = null): Tenant
    {
        $site = app(TenantServiceInterface::class)->createTenant($this->owner, array_filter(['store_name' => $name, 'domain' => Str::slug($name), 'template_key' => $template]), $kind);
        $this->schemas[] = $site->schema_name;
        (new ProvisionTenant($site->id))->handle();

        return Tenant::query()->findOrFail($site->id);
    }

    private function product(Tenant $site): SiteProduct
    {
        return app(TenantScope::class)->run($site, function (): SiteProduct {
            $product = SiteProduct::create(['slug' => 'indigo-kurta', 'name' => 'Indigo kurta', 'description' => 'Cotton.', 'price_minor' => 120000, 'currency' => 'INR', 'stock_quantity' => 5, 'status' => 'published']);
            SiteProductVariant::create(['product_id' => $product->id, 'title' => 'Default', 'stock_quantity' => 5, 'position' => 0]);

            return $product;
        });
    }

    private function off(string ...$keys): void
    {
        app(ToolSwitches::class)->save(ToolCatalog::keys(), array_values(array_diff(ToolCatalog::keys(), $keys)), $this->owner->id);
    }

    /** Route names behind the links, forms and background requests of a page. @return array<string, string> name => address */
    private function linksOf(string $html): array
    {
        preg_match_all('/<form\b[^>]*?\baction="([^"]+)"[^>]*>(?:\s*<input[^>]*>)*/i', $html, $forms, PREG_SET_ORDER);
        $found = [];
        foreach ($forms as $form) {
            $method = preg_match('/name="_method" value="([A-Z]+)"/', $form[0], $m) ? $m[1] : (preg_match('/method="post"/i', $form[0]) ? 'POST' : 'GET');
            $found[] = [$method, $form[1]];
        }
        preg_match_all('/\b(?:href|data-[a-z-]+)="((?:https?:\/\/|\/)[^"]+)"/', $html, $links);
        foreach ($links[1] as $url) {
            array_push($found, ['GET', $url], ['POST', $url]);
        }
        $names = [];
        foreach ($found as [$method, $url]) {
            try {
                $names[(string) Route::getRoutes()->match(Request::create(html_entity_decode($url), $method))->getName()] = $method.' '.$url;
            } catch (Throwable) {
                continue; // Files and addresses of other websites.
            }
        }

        return $names;
    }

    /** @return list<string> links of a page that lead to something switched off */
    private function blockedLinks(string $html, string $where): array
    {
        $blocked = array_filter($this->linksOf($html), fn ($name) => app(ToolSwitches::class)->blocking($name) !== null, ARRAY_FILTER_USE_KEY);

        return array_map(fn ($url) => $where.' leads to '.$url, array_values($blocked));
    }

    public function test_no_link_leads_to_a_tool_that_is_off(): void
    {
        $store = $this->site('Kora Books', 'ecommerce');
        $studio = $this->site('Lune Studio', 'dynamic_website');
        $hotel = $this->site('Atlas Stays', 'dynamic_website', 'hotel-grand-atlas');
        $w = $store->workspace_id;
        $now = ['created_at' => now(), 'updated_at' => now()];
        $plan = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $plan, 'code' => 'all', 'name' => 'All', 'category' => 'ecommerce', 'version' => 1, 'active' => true] + $now);
        foreach (['ai.assistants' => 3, 'ai.sources' => 5, 'ai.knowledge_bytes' => 9000000, 'ai.storefront_chatbot' => 1, 'ai.deployments' => 3, 'calendar.event_types' => 5, 'calendar.payments' => 1, 'calendar.api' => 1, 'calendar.sync' => 1] as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $w, 'plan_id' => $plan, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addYear()] + $now);
        $assistant = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $assistant, 'workspace_id' => $w, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $this->owner->id, 'active' => true, 'active_release_id' => (string) Str::uuid()] + $now);
        Schedule::create(['workspace_id' => $w, 'user_id' => $this->owner->id, 'name' => 'Hours', 'timezone' => 'Asia/Kolkata', 'weekly' => Schedule::defaultWeekly(), 'overrides' => [], 'is_default' => true]);
        $type = EventType::create(['workspace_id' => $w, 'slug' => 'intro', 'title' => 'Intro', 'kind' => 'one_on_one', 'durations' => [30], 'location' => 'phone', 'created_by' => $this->owner->id]);
        $type->hosts()->attach($this->owner->id, ['weight' => 1, 'is_active' => true]);
        $page = BookingPage::create(['workspace_id' => $w, 'slug' => 'kora-desk', 'title' => 'Kora desk']);
        $page->eventTypes()->attach($type->id, ['position' => 0]);
        app(\App\Services\SiteConnections::class)->saveForPage($this->owner, $page, [$store->id]);
        app(SitePageService::class)->publish($this->owner, $store);
        app(SitePageService::class)->publish($this->owner, $hotel);
        $product = $this->product($store);
        $this->off(); // Everything on, also what starts off.
        $channel = app(\App\Services\Inventory\Channels::class)->connectStore($this->owner, DB::table('workspaces')->where('id', $w)->first(), (string) $store->id);
        $item = \App\Models\Inventory\Item::query()->sole();
        \App\Models\Inventory\Order::create(['workspace_id' => $w, 'channel_id' => $channel->id, 'external_id' => '1', 'number' => 'KB-1', 'status' => 'open', 'ordered_at' => now()]);

        $site = fn (Tenant $s, string ...$paths) => array_map(fn ($p) => self::APP.'/sites/'.$s->id.'/'.$p, $paths);
        $every = ['leads', 'email', 'booking-chat', 'team', 'editor', 'editor/custom-code'];
        $screens = [
            ...array_map(fn ($p) => self::APP.'/'.$p, ['dashboard', 'settings', 'calendar?workspace='.$w, 'calendar/new?workspace='.$w, 'calendar/types?workspace='.$w, 'calendar/types/'.$type->id, 'calendar/availability?workspace='.$w,
                'calendar/pages?workspace='.$w, 'calendar/contacts?workspace='.$w, 'calendar/payments?workspace='.$w, 'calendar/insights?workspace='.$w, 'calendar/developers?workspace='.$w,
                'ai/assistants?workspace='.$w, 'ai/assistants/'.$assistant.'/knowledge', 'ai/assistants/'.$assistant.'/playground', 'ai/assistants/'.$assistant.'/deployments',
                'ai/inbox?workspace='.$w, 'ai/inbox/settings?workspace='.$w, 'ai/usage?workspace='.$w, 'billing?workspace='.$w, 'wallet', 'inventory?workspace='.$w, 'inventory/products/'.$item->id, 'inventory/channels?workspace='.$w, 'inventory/channels/'.$channel->id, 'inventory/channels/connect/amazon', 'inventory/orders?workspace='.$w, 'inventory/history?workspace='.$w, 'connect-ai', 'make-commerce', 'make-website', 'book/kora-desk', 'book/kora-desk/intro',
                'templates/ecommerce-modern-store/preview', 'templates/hotel-grand-atlas/preview', 'sites/'.$store->id.'/provisioning', 'sites/'.$studio->id.'/preview']),
            ...$site($store, 'orders', 'products', 'products/create', 'products/'.$product->id.'/edit', 'categories', 'categories/create', 'collections', 'collections/create', 'payment-settings', 'shipping', ...$every),
            ...$site($studio, 'projects', 'projects/create', ...$every), ...$site($hotel, 'hotels', ...$every),
            ...array_map(fn ($p) => 'http://'.$store->platform_host.$p, ['/', '/shop', '/products/'.$product->slug, '/cart', '/account/login']),
        ];
        $content = [];
        foreach ($screens as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            // Menus are the same everywhere, so they are checked once per tool; here only what a screen adds.
            $content[$url] = $this->linksOf(str_contains($html, 'id="app-side"') ? (string) strstr($html, 'id="main"') : $html);
        }

        $checked = 0;
        $blocked = [];
        foreach (ToolCatalog::keys() as $key) {
            $this->off($key);
            foreach ([self::APP.'/dashboard', ...$site($store, 'team'), ...$site($studio, 'team'), ...$site($hotel, 'leads')] as $url) {
                $response = $this->get($url);
                if ($response->getStatusCode() === 200) {
                    array_push($blocked, ...$this->blockedLinks($response->getContent(), $url.' without '.$key));
                }
            }
            foreach ($content as $url => $links) {
                if (array_filter(array_keys($links), fn ($name) => app(ToolSwitches::class)->blocking($name) !== null) === []) {
                    continue;
                }
                $response = $this->get($url);
                $this->assertContains($response->getStatusCode(), [200, 404], $url.' without '.$key);
                array_push($blocked, ...$this->blockedLinks($response->getContent(), $url.' without '.$key));
                $checked++;
            }
        }
        $this->assertGreaterThan(60, $checked);

        // Everything off at once: the account still opens and shows only what is always on.
        $this->off(...ToolCatalog::keys());
        foreach (['/dashboard', '/settings'] as $path) {
            $html = $this->get(self::APP.$path)->assertOk()->assertDontSee('AI credits')->assertDontSee('New site')->getContent();
            array_push($blocked, ...$this->blockedLinks($html, $path.' without anything'));
        }
        $this->assertSame([], $blocked);
        $this->get('http://'.$store->platform_host.'/')->assertOk();
        $this->get('http://'.$hotel->platform_host.'/stays')->assertOk();
    }

    public function test_a_store_without_checkout_shows_products_and_keeps_placed_orders(): void
    {
        $store = $this->site('Varnam', 'ecommerce');
        app(SitePageService::class)->publish($this->owner, $store);
        $base = 'http://'.$store->platform_host;
        $product = $this->product($store);
        $this->get($base.'/products/'.$product->slug)->assertOk()->assertSee('/cart/add', false)->assertSee('aria-label="Cart,', false);

        foreach (['orders.checkout', 'orders'] as $key) {
            $this->off($key);
            $this->get($base.'/products/'.$product->slug)->assertOk()->assertSee($product->name)->assertSee('This store is not taking orders online right now.')
                ->assertDontSee('/cart/add', false)->assertDontSee('aria-label="Cart,', false);
            $this->get($base.'/shop')->assertOk()->assertDontSee('/cart/add', false);
            $this->get($base.'/cart')->assertNotFound()->assertSee('This store is not taking orders online right now. Please contact the store directly.')->assertDontSee('Go to your sites');
            $this->post($base.'/cart/add', ['product_id' => $product->id, 'quantity' => 1])->assertNotFound();
            $this->post($base.'/checkout')->assertNotFound();
            // Orders already placed: the shopper's list opens (sign-in), and payment confirmations are still taken.
            $this->get($base.'/account/orders')->assertRedirect();
            $this->assertNull(app(ToolSwitches::class)->blocking('storefront.order.pay'));
            $this->assertNull(app(ToolSwitches::class)->blocking('storefront.webhooks.payments'));
        }
        $this->get(self::APP.'/sites/'.$store->id.'/orders')->assertNotFound();
        $this->off('orders.checkout');
        $this->get(self::APP.'/sites/'.$store->id.'/orders')->assertOk();
    }

    public function test_the_first_screen_of_a_site_is_one_that_is_on(): void
    {
        $store = $this->site('Varnam', 'ecommerce');
        $tools = app(ToolSwitches::class);
        $this->assertSame(route('admin.orders.index', $store->id), $tools->siteHome($store));
        $this->off('orders');
        $this->assertSame(route('sites.products', $store->id), $tools->siteHome($store));
        $this->off('orders', 'products', 'categories', 'collections', 'design');
        $this->assertSame(route('sites.leads', $store->id), $tools->siteHome($store));
        $this->off(...ToolCatalog::keys());
        $this->assertSame(route('dashboard'), $tools->siteHome($store));
    }

    public function test_a_hotel_can_stop_taking_requests(): void
    {
        $hotel = $this->site('Atlas Stays', 'dynamic_website', 'hotel-grand-atlas');
        $service = app(HotelBookingService::class);
        $service->saveLocation($this->owner, $hotel, ['name' => 'Jaipur', 'city' => 'Jaipur', 'active' => true]);
        app(SitePageService::class)->publish($this->owner, $hotel);
        $base = 'http://'.$hotel->platform_host;
        foreach (['hotels.requests', 'hotels'] as $key) {
            $this->off($key);
            $this->get($base.'/stays')->assertOk()->assertDontSee('Send booking request');
            $this->post($base.'/booking-requests', ['guest_name' => 'Ravi'])->assertNotFound()->assertSee('This hotel is not taking booking requests online right now.');
        }
        $this->assertSame(0, app(TenantScope::class)->run($hotel, fn () => HotelBooking::query()->count()));
    }

    public function test_the_platform_owner_still_makes_templates_while_design_is_off(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $store = $this->site('Varnam', 'ecommerce');
        $this->actingAs($admin)->post(self::APP.'/platform/templates', ['name' => 'Quiet Shop', 'key' => '', 'kind' => 'ecommerce', 'style' => 'ecommerce-modern-store', 'based_on' => 'ecommerce-modern-store', 'description' => 'Quiet.'])->assertRedirect();
        $workspace = Tenant::query()->findOrFail(DB::table('site_templates')->where('key', 'quiet-shop')->value('workspace_tenant_id'));
        $this->schemas[] = $workspace->schema_name;
        (new ProvisionTenant($workspace->id))->handle();
        $this->off('design');
        $this->get(self::APP.'/sites/'.$workspace->id.'/editor')->assertOk();
        $this->getJson(self::APP.'/sites/'.$workspace->id.'/editor/state')->assertOk();
        $this->get(self::APP.'/sites/'.$store->id.'/editor')->assertNotFound()->assertSee('Design is switched off');
        $this->actingAs($this->owner)->get(self::APP.'/sites/'.$store->id.'/editor')->assertNotFound();
        $this->get(self::APP.'/sites/'.$store->id.'/design')->assertNotFound();
    }

    public function test_the_booking_section_can_be_edited_but_not_added_while_booking_is_off(): void
    {
        $store = $this->site('Varnam', 'ecommerce');
        $state = fn () => collect($this->getJson(self::APP.'/sites/'.$store->id.'/editor/state')->assertOk()->json('definitions'))->firstWhere('key', 'booking');
        $this->assertArrayNotHasKey('off', $state());
        $this->off('calendar');
        $this->assertTrue($state()['off']);
        $this->off('connections');
        $this->assertTrue($state()['off']);
    }
}

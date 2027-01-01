<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Services\SitePageService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;

/** A real, published site in a schema of its own, on the disposable PostgreSQL database. */
trait MakesStores
{
    private array $schemas = [];

    private User $owner;

    private function makeStores(): void
    {
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $this->schemas[] = $schema = 'stores_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config()->set('session.driver', 'database');
        Http::preventStrayRequests();
        Mail::fake();
        $this->withoutVite();
        $this->owner = $this->person();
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

    private function person(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'city' => 'Jaipur', 'state' => 'Rajasthan', 'country' => 'India', 'postal_code' => '302001']);
    }

    private function site(string $slug, string $type = 'ecommerce', array $more = []): Tenant
    {
        $site = app(TenantServiceInterface::class)->createTenant($this->owner, $more + ['store_name' => 'Varnam Test', 'domain' => $slug], $type);
        $this->schemas[] = $site->schema_name;
        (new ProvisionTenant($site->id))->handle();
        app(SitePageService::class)->publish($this->owner, $site->refresh());

        return $site;
    }

    private function in(Tenant $site, callable $do): mixed
    {
        tenancy()->initialize($site);
        try {
            return $do();
        } finally {
            tenancy()->end();
        }
    }

    private function product(Tenant $site, string $name, int $price, int $stock = 10, array $more = []): SiteProduct
    {
        return $this->in($site, function () use ($name, $price, $stock, $more): SiteProduct {
            $product = new SiteProduct(['slug' => Str::slug($name), 'name' => $name, 'description' => $name.'.', 'price_minor' => $price, 'currency' => 'INR', 'stock_quantity' => $stock, 'status' => 'published']);
            $product->forceFill($more)->save();
            SiteProductVariant::create(['product_id' => $product->id, 'title' => 'Default', 'stock_quantity' => $stock, 'position' => 0]);

            return $product;
        });
    }

    /** Signs in a shopper of this store, in a session of their own. */
    private function shopper(Tenant $site, string $email = 'priya@example.com', array $more = []): void
    {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->in($site, fn () => Customer::query()->where('email', $email)->exists() ?: Customer::create($more + ['name' => 'Priya Nair', 'email' => $email, 'password' => 'correct-horse-9']));
        $this->post($this->host($site).'/account/login', ['email' => $email, 'password' => 'correct-horse-9'])->assertRedirect($this->host($site).'/account');
    }

    private function host(Tenant $site): string
    {
        return 'http://'.$site->platform_host;
    }

    /** A screen of the tool, as its owner. */
    private function tool(Tenant $site, string $path = ''): string
    {
        $this->actingAs($this->owner);

        return 'http://127.0.0.1/sites/'.$site->id.$path;
    }

    private function address(array $more = []): array
    {
        return $more + ['shipping_name' => 'Priya Nair', 'shipping_phone' => '+91 98201 44617', 'shipping_address' => 'Flat 3B, 14 Lane 6', 'shipping_city' => 'Pune',
            'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001', 'payment_method' => 'cod'];
    }

    private function business(array $more = []): array
    {
        return $more + ['legal_name' => 'Varnam Textiles', 'address' => '12 MG Road, Pune 411001', 'city' => 'Pune', 'email' => 'care@varnam.test', 'phone' => '+91 98765 43210', 'timezone' => 'Asia/Kolkata',
            'gst_on' => '0', 'gst_rate' => '1800', 'return_days' => '10', 'dispatch_days' => '2', 'delivery_days' => '5', 'return_paid_by' => 'buyer'];
    }
}

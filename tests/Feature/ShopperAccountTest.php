<?php

namespace Tests\Feature;

use App\Http\Middleware\StorefrontSessionGuard;
use App\Mail\StorefrontPasswordReset;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerAddress;
use App\Models\Tenant\Order;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Services\SitePageService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Shopper account settings (design/notes/ACCOUNT.md): saved addresses, profile, email, password
 * (other sessions end), forgot password by email, deleting the account, checkout addresses.
 */
class ShopperAccountTest extends TestCase
{
    private array $schemas = [];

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
        $schema = 'account_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config()->set('session.driver', 'database');
        $owner = User::factory()->create(['role' => 'admin', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001']);
        $tenant = app(TenantServiceInterface::class)->createTenant($owner, ['store_name' => 'Varnam Test', 'domain' => 'varnam-acc'], 'ecommerce');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $this->store = $tenant->refresh();
        app(SitePageService::class)->publish($owner, $this->store);
        $this->base = 'http://'.$this->store->platform_host;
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

    public function test_saved_addresses_keep_one_default_and_belong_to_their_shopper(): void
    {
        $priya = $this->shopper('priya@example.com');
        $this->signIn('priya@example.com');
        $this->get($this->base.'/account/addresses')->assertOk();
        $this->get($this->base.'/account/addresses/new')->assertOk();

        $this->post($this->base.'/account/addresses', $this->addressInput(['postal_code' => '41100']))->assertSessionHasErrors('postal_code');
        $this->post($this->base.'/account/addresses', $this->addressInput(['label' => 'other', 'label_other' => '']))->assertSessionHasErrors('label_other');
        $this->post($this->base.'/account/addresses', $this->addressInput())->assertRedirect($this->base.'/account/addresses');
        $this->post($this->base.'/account/addresses', $this->addressInput(['label' => 'work', 'line_1' => '5th floor, Baner Road', 'is_default' => '1']))->assertRedirect();
        $this->post($this->base.'/account/addresses', $this->addressInput(['label' => 'other', 'label_other' => "Mom's place", 'line_1' => '12 MG Road', 'city' => 'Jaipur', 'state' => 'rajasthan', 'postal_code' => '302 001']))->assertRedirect();

        [$home, $work, $mom] = $this->inTenant(fn () => CustomerAddress::query()->orderBy('id')->get()->all());
        $this->assertSame([false, true, false], [$home->is_default, $work->is_default, $mom->is_default]);
        $this->assertSame(["Mom's place", 'Rajasthan', '302001'], [$mom->label, $mom->state, $mom->postal_code]);
        $this->get($this->base.'/account/addresses/'.$home->id.'/edit')->assertOk();

        $this->put($this->base.'/account/addresses/'.$home->id, $this->addressInput(['name' => 'Priya N.', 'is_default' => '1']))->assertRedirect();
        $this->assertSame([true, false], $this->inTenant(fn () => [$home->fresh()->is_default, $work->fresh()->is_default]));
        $this->post($this->base.'/account/addresses/'.$mom->id.'/default')->assertRedirect();
        $this->delete($this->base.'/account/addresses/'.$mom->id)->assertRedirect();
        $this->assertSame(1, $this->inTenant(fn () => CustomerAddress::query()->where('is_default', true)->count()), 'deleting the default promotes another');

        // Another shopper cannot touch these.
        $this->shopper('ravi@example.com');
        $this->signIn('ravi@example.com');
        $this->get($this->base.'/account/addresses/'.$home->id.'/edit')->assertNotFound();
        $this->delete($this->base.'/account/addresses/'.$home->id)->assertNotFound();
        $this->assertSame(2, $this->inTenant(fn () => $priya->addresses()->count()));
    }

    public function test_profile_email_and_password_change_and_other_sessions_end(): void
    {
        $this->shopper('priya@example.com');
        $this->shopper('ravi@example.com');
        $this->signIn('priya@example.com');
        $this->get($this->base.'/account/settings')->assertOk();

        $this->put($this->base.'/account/settings/profile', ['name' => 'Priya Nair', 'phone' => '+91 98201 44617', 'marketing_opt_in' => '1'])->assertRedirect($this->base.'/account/settings');
        $this->assertSame([true, '+91 98201 44617'], $this->inTenant(fn () => [Customer::where('email', 'priya@example.com')->value('marketing_opt_in'), Customer::where('email', 'priya@example.com')->value('phone')]));

        $this->put($this->base.'/account/settings/email', ['email' => 'priya.n@example.com', 'current_password' => 'wrong-password'])->assertSessionHasErrorsIn('email', 'current_password');
        $this->put($this->base.'/account/settings/email', ['email' => 'RAVI@example.com', 'current_password' => 'correct-horse-9'])->assertSessionHasErrorsIn('email', 'email');
        $this->put($this->base.'/account/settings/email', ['email' => 'Priya.N@example.com', 'current_password' => 'correct-horse-9'])->assertSessionHasNoErrors();

        $this->put($this->base.'/account/settings/password', ['current_password' => 'correct-horse-9', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrorsIn('password', 'password');
        $this->put($this->base.'/account/settings/password', ['current_password' => 'nope-nope-1', 'password' => 'new-saree-42', 'password_confirmation' => 'new-saree-42'])->assertSessionHasErrorsIn('password', 'current_password');
        $this->put($this->base.'/account/settings/password', ['current_password' => 'correct-horse-9', 'password' => 'new-saree-42', 'password_confirmation' => 'new-saree-42'])->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant(fn () => Hash::check('new-saree-42', Customer::where('email', 'priya.n@example.com')->value('password'))));
        // This session stays signed in…
        $this->get($this->base.'/account/settings')->assertOk();
        // …but a session from before the change (an old fingerprint) is signed out.
        $this->withSession([StorefrontSessionGuard::KEY => 'stale-fingerprint'])->get($this->base.'/account/settings')->assertRedirect($this->base.'/account/login');
    }

    public function test_forgot_password_emails_a_one_time_link_and_says_the_same_for_unknown_addresses(): void
    {
        Mail::fake();
        $this->shopper('priya@example.com');
        $this->get($this->base.'/account/forgot-password')->assertOk();
        $this->post($this->base.'/account/forgot-password', ['email' => 'nobody@example.com'])->assertRedirect($this->base.'/account/forgot-password')->assertSessionHas('status');
        Mail::assertNothingSent();

        $this->post($this->base.'/account/forgot-password', ['email' => 'Priya@Example.com'])->assertSessionHas('status');
        $url = null;
        Mail::assertSent(StorefrontPasswordReset::class, function (StorefrontPasswordReset $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('priya@example.com') && $mail->storeName !== '';
        });
        $this->assertStringStartsWith($this->base.'/account/reset-password/', (string) $url);
        $token = basename((string) parse_url((string) $url, PHP_URL_PATH));
        $this->get((string) $url)->assertOk();

        $this->post($this->base.'/account/reset-password', ['token' => str_repeat('x', 64), 'email' => 'priya@example.com', 'password' => 'fresh-start-77', 'password_confirmation' => 'fresh-start-77'])->assertSessionHasErrors('email');
        $this->post($this->base.'/account/reset-password', ['token' => $token, 'email' => 'priya@example.com', 'password' => 'fresh-start-77', 'password_confirmation' => 'fresh-start-77'])->assertRedirect($this->base.'/account');
        $this->assertTrue($this->inTenant(fn () => Hash::check('fresh-start-77', Customer::where('email', 'priya@example.com')->value('password'))));
        $this->post($this->base.'/account/logout');
        $this->post($this->base.'/account/reset-password', ['token' => $token, 'email' => 'priya@example.com', 'password' => 'again-again-1', 'password_confirmation' => 'again-again-1'])->assertSessionHasErrors('email');
    }

    public function test_deleting_an_account_removes_personal_details_and_keeps_orders(): void
    {
        $priya = $this->shopper('priya@example.com');
        $this->inTenant(function () use ($priya): void {
            $priya->addresses()->create(['label' => 'home', 'name' => 'Priya', 'phone' => '98201', 'line_1' => '14 Lane 6', 'city' => 'Pune', 'state' => 'Maharashtra', 'postal_code' => '411001', 'country' => 'IN', 'is_default' => true]);
            Order::create(['order_number' => 'ORD-KEEP1', 'customer_id' => $priya->id, 'status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cod', 'subtotal_minor' => 1000, 'total_minor' => 1000, 'shipping_name' => 'Priya Nair']);
        });
        $this->signIn('priya@example.com');
        $this->delete($this->base.'/account', ['current_password' => 'correct-horse-9', 'confirm' => 'delete'])->assertSessionHasErrorsIn('delete', 'confirm');
        $this->delete($this->base.'/account', ['current_password' => 'wrong', 'confirm' => 'DELETE'])->assertSessionHasErrorsIn('delete', 'current_password');
        $this->delete($this->base.'/account', ['current_password' => 'correct-horse-9', 'confirm' => 'DELETE'])->assertRedirect();

        $gone = $this->inTenant(fn () => $priya->fresh());
        $this->assertSame('Deleted customer', $gone->name);
        $this->assertStringEndsWith('@deleted.invalid', $gone->email);
        $this->assertNotNull($gone->deleted_at);
        $this->assertSame([0, 1], $this->inTenant(fn () => [CustomerAddress::count(), Order::where('customer_id', $priya->id)->count()]));
        $this->get($this->base.'/account')->assertRedirect($this->base.'/account/login');
        $this->post($this->base.'/account/login', ['email' => 'priya@example.com', 'password' => 'correct-horse-9'])->assertSessionHasErrors();
    }

    public function test_checkout_saves_a_new_address_once(): void
    {
        $this->shopper('priya@example.com');
        $product = $this->inTenant(function (): SiteProduct {
            $p = SiteProduct::create(['slug' => 'stole', 'name' => 'Stole', 'description' => 'Stole.', 'price_minor' => 90000, 'currency' => 'INR', 'stock_quantity' => 9, 'status' => 'published']);
            SiteProductVariant::create(['product_id' => $p->id, 'title' => 'Default', 'stock_quantity' => 9, 'position' => 0]);

            return $p;
        });
        $this->signIn('priya@example.com');
        $order = ['shipping_name' => 'Priya Nair', 'shipping_phone' => '+91 98201 44617', 'shipping_address' => 'Flat 3B, Koregaon Park', 'shipping_city' => 'Pune', 'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001', 'payment_method' => 'cod', 'save_address' => '1'];
        foreach ([1, 2] as $_) {
            $this->post($this->base.'/cart/add', ['product_id' => $product->id, 'quantity' => 1])->assertSessionHasNoErrors();
            $this->get($this->base.'/checkout')->assertOk();
            $this->post($this->base.'/checkout', $order)->assertRedirect();
        }
        $saved = $this->inTenant(fn () => CustomerAddress::query()->get());
        $this->assertCount(1, $saved);
        $this->assertSame(['Priya Nair', '+91 98201 44617', true], [$saved[0]->name, $saved[0]->phone, $saved[0]->is_default]);
    }

    private function addressInput(array $overrides = []): array
    {
        return $overrides + ['label' => 'home', 'name' => 'Priya Nair', 'phone' => '+91 98201 44617', 'line_1' => 'Flat 3B, 14 Lane 6, Koregaon Park', 'line_2' => '', 'city' => 'Pune', 'state' => 'Maharashtra', 'postal_code' => '411001'];
    }

    private function shopper(string $email): Customer
    {
        return $this->inTenant(fn () => Customer::create(['name' => 'Priya Nair', 'email' => $email, 'password' => 'correct-horse-9']));
    }

    private function signIn(string $email): void
    {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->post($this->base.'/account/login', ['email' => $email, 'password' => 'correct-horse-9'])->assertRedirect($this->base.'/account');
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
}

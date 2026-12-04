<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\BillingPlan;
use App\Models\BillingSubscription;
use App\Models\Workspace;
use App\Models\PlatformWebhookEvent;
use App\Models\BillingCheckoutIntent;
use App\Services\EntitlementService;
use App\Services\BillingAdminService;
use App\Services\SubscriptionService;
use App\Services\CheckoutIntentService;
use App\Services\ProviderPriceService;
use App\Billing\FeatureCatalog;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Http\UploadedFile;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Validation\ValidationException;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use RuntimeException;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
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
        $this->assertSame($database, DB::scalar('select current_database()'));
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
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

    public function test_database_queue_provisions_two_isolated_categories_and_replay_is_idempotent(): void
    {
        $a = $this->reserve(' Shop-One ', 'ecommerce');
        $b = $this->reserve('shop-two', 'dynamic_website');
        $this->assertSame('shop-one', $a->slug);
        $this->assertNotSame($a->schema_name, $b->schema_name);
        $this->assertSame('provisioning', $a->status);
        $this->assertSame(0, DB::table('domains')->count());

        foreach ([$a, $b] as $tenant) {
            $queued = Queue::connection('provisioning')->pop();
            $this->assertNotNull($queued);
            $queued->fire();
            $queued->delete();
            $tenant->refresh();
            $this->assertSame('active', $tenant->status);
            $this->assertSame($tenant->platform_host, $tenant->domains()->sole()->domain);
            (new ProvisionTenant($tenant->id))->handle();
        }

        foreach ([[$a, '2026_05_20_141839'], [$b, '2026_05_20_141911']] as [$tenant, $version]) {
            tenancy()->initialize($tenant);
            try {
                $this->assertSame($tenant->schema_name, DB::scalar('select current_schema()'));
                $this->assertTrue(Gate::forUser($this->owner)->allows('manage', $tenant));
                $expected = $tenant->site_type === 'ecommerce' ? 7 : 5;
                $this->assertSame($expected, DB::table('migrations')->count());
                $this->assertTrue(DB::table('migrations')->where('migration', $version.'_create_shample_table')->exists());
                $this->assertSame(0, DB::table('site_settings')->count());
                DB::table('site_settings')->insert(['key' => 'site', 'value' => json_encode($tenant->slug)]);
            } finally {
                tenancy()->end();
            }
        }
        tenancy()->initialize($a);
        try {
            $this->assertSame('"shop-one"', DB::table('site_settings')->value('value'));
        } finally {
            tenancy()->end();
        }
        $this->assertSame($this->schemas[0], DB::scalar('select current_schema()'));
        $this->assertNull(DB::scalar("select to_regclass('site_settings')"));
    }

    public function test_failure_rolls_back_schema_and_can_be_retried_after_conflict_is_resolved(): void
    {
        $tenant = $this->reserve('retry-site');
        $tenant->domains()->create(['domain' => $tenant->platform_host]);
        $job = new ProvisionTenant($tenant->id);
        try {
            $job->handle();
            $this->fail('Domain collision must prevent activation.');
        } catch (RuntimeException $failure) {
            $tenant->refresh();
            $this->assertSame('provisioning_failed', $tenant->status);
            $this->assertSame('Site provisioning failed. Reference '.$tenant->incident_id, $failure->getMessage());
        }
        $this->assertNull(DB::scalar('select to_regnamespace(?)', [$tenant->schema_name]));
        $this->assertSame($this->schemas[0], DB::scalar('select current_schema()'));
        $tenant->domains()->delete();
        $job->handle();
        $this->assertSame('active', $tenant->refresh()->status);
        $this->assertNull($tenant->incident_id);
    }

    public function test_invalid_reserved_and_duplicate_slugs_do_not_enqueue_work(): void
    {
        $this->reserve('example');
        foreach ([' EXAMPLE ', 'ADMIN', 'bad.name', '-invalid', 'bad-', 'a', str_repeat('x', 64)] as $invalid) {
            try {
                $this->reserve($invalid);
                $this->fail('Expected rejection.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('domain', $failure->errors());
            }
        }
        $this->assertSame(1, Tenant::count());
        $this->assertSame(1, DB::table('jobs')->count());
        $legacy = new Tenant(['id' => 'old-store']);
        $this->assertSame('tenantold-store', $legacy->database()->getName());
    }

    public function test_owner_sees_status_page_and_other_owner_cannot_view_it(): void
    {
        $tenant = $this->reserve('owner-status');
        $url = route('sites.provisioning', ['tenantId' => $tenant->id]);

        $this->actingAs($this->owner)->get($url)
            ->assertOk()->assertSee('Your site is being prepared.');

        $other = User::factory()->create(['role' => 'admin']);
        $this->actingAs($other)->get($url)->assertNotFound();
    }

    public function test_browser_submission_redirects_to_owned_status_page(): void
    {
        $this->actingAs($this->owner)->post('/build-ecommerce', [
            'store_name' => 'Browser shop',
            'domain' => 'browser-shop',
        ])->assertStatus(303);

        $tenant = Tenant::query()->where('slug', 'browser-shop')->sole();
        $this->get(route('sites.provisioning', ['tenantId' => $tenant->id]))
            ->assertOk()->assertSee('Your site is being prepared.');
    }

    public function test_dashboard_lists_only_sites_owned_by_signed_in_account(): void
    {
        $mine = $this->reserve('my-dashboard-site');
        $other = User::factory()->create(['role' => 'admin']);
        $this->actingAs($other)->get('/dashboard')
            ->assertOk()->assertDontSee($mine->slug);

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()->assertSee($mine->slug)->assertSee('Setting up');
    }

    public function test_new_customer_verifies_email_before_provisioning(): void
    {
        Notification::fake();
        $this->post('/auth/register', [
            'name' => 'New Owner', 'email' => 'new-owner@example.test',
            'password' => 'Example#12345', 'password_confirmation' => 'Example#12345',
            'city' => 'City', 'state' => 'State', 'country' => 'Country', 'postal_code' => '12345',
            'role' => 'super_admin',
        ])->assertRedirectToRoute('verification.notice');

        $user = User::query()->where('email', 'new-owner@example.test')->sole();
        $this->assertSame('customer_owner', $user->role);
        $this->get('/make-commerce')->assertForbidden();
        Notification::assertSentTo($user, VerifyEmail::class);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->get($link)->assertRedirectToRoute('dashboard');
        $this->get('/make-commerce')->assertOk();
    }

    public function test_registration_normalizes_email_and_rejects_case_variant_duplicate(): void
    {
        Notification::fake();
        $payload = [
            'name' => 'Normalized Owner', 'email' => ' NORMALIZED@EXAMPLE.TEST ',
            'password' => 'Example#12345', 'password_confirmation' => 'Example#12345',
            'city' => 'City', 'state' => 'State', 'country' => 'Country', 'postal_code' => '12345',
        ];
        $this->post('/auth/register', $payload)->assertRedirectToRoute('verification.notice');
        $this->assertSame(1, User::query()->where('email', 'normalized@example.test')->count());
        $this->post('/auth/logout');
        $this->post('/auth/register', array_replace($payload, ['email' => 'normalized@example.test']))
            ->assertSessionHasErrors('email');
    }

    public function test_workspace_membership_controls_site_visibility_and_management(): void
    {
        $tenant = $this->reserve('team-site');
        $tenant->update(['status' => 'active']);
        $admin = User::factory()->create(['role' => 'customer_admin']);
        $staff = User::factory()->create(['role' => 'customer_staff']);
        $outsider = User::factory()->create(['role' => 'customer_admin']);

        foreach ([[$admin, 'admin'], [$staff, 'staff']] as [$user, $role]) {
            DB::table('workspace_memberships')->insert([
                'workspace_id' => $tenant->workspace_id,
                'user_id' => $user->id,
                'role' => $role,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $url = route('sites.provisioning', ['tenantId' => $tenant->id]);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('team-site');
        $this->get($url)->assertOk();
        $this->assertTrue(Gate::forUser($admin)->allows('manage', $tenant));
        $this->actingAs($staff)->get('/dashboard')->assertOk()->assertSee('team-site');
        $this->assertFalse(Gate::forUser($staff)->allows('manage', $tenant));
        $this->actingAs($outsider)->get('/dashboard')->assertOk()->assertDontSee('team-site');
        $this->get($url)->assertNotFound();
        $this->assertFalse(Gate::forUser($outsider)->allows('manage', $tenant));

        $teamUrl = route('sites.team', ['tenantId' => $tenant->id]);
        $this->get($teamUrl)->assertNotFound();
        $this->actingAs($this->owner)->get($teamUrl)
            ->assertOk()->assertSee($admin->email)->assertSee($staff->email);
        $this->post(route('sites.team.remove', ['tenantId' => $tenant->id, 'memberId' => $this->owner->id]))
            ->assertNotFound();
        $this->post(route('sites.team.remove', ['tenantId' => $tenant->id, 'memberId' => $admin->id]))
            ->assertRedirect();

        $this->actingAs($admin)->get($url)->assertNotFound();
        $this->assertFalse(Gate::forUser($admin)->allows('manage', $tenant));
    }

    public function test_only_owner_can_invite_and_verified_matching_recipient_can_accept_once(): void
    {
        Notification::fake();
        $tenant = $this->reserve('invite-site');
        $tenant->update(['status' => 'active']);
        $recipient = User::factory()->create(['email' => 'invitee@example.test', 'role' => 'customer_owner']);
        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $url = route('sites.invitations.store', ['tenantId' => $tenant->id]);

        $this->actingAs($outsider)->post($url, [
            'email' => $recipient->email, 'role' => 'admin',
        ])->assertForbidden();
        $this->assertSame(0, DB::table('workspace_invitations')->count());

        $this->actingAs($this->owner)->post($url, [
            'email' => $recipient->email, 'role' => 'owner',
        ])->assertSessionHasErrors('role');
        $this->post($url, [
            'email' => $recipient->email, 'role' => 'admin',
        ])->assertRedirect();

        $token = null;
        Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, function ($notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);
        $this->assertSame(0, DB::table('workspace_memberships')->where('user_id', $recipient->id)->count());
        $accept = route('invitations.accept', ['token' => $token]);
        $this->actingAs($outsider)->post($accept)->assertNotFound();
        $this->actingAs($recipient)->get(route('invitations.show', ['token' => $token]))->assertOk();
        $this->post($accept)->assertRedirectToRoute('dashboard');
        $this->post($accept)->assertNotFound();
        $this->assertSame('admin', DB::table('workspace_memberships')
            ->where('workspace_id', $tenant->workspace_id)->where('user_id', $recipient->id)->value('role'));
        $this->get('/dashboard')->assertSee('invite-site');
    }

    public function test_entitlements_are_workspace_scoped_and_deny_expired_or_past_due_subscriptions(): void
    {
        $site = $this->reserve('billing-site');
        $site->update(['status' => 'active']);
        $other = $this->reserve('other-billing-site');
        $other->update(['status' => 'active']);
        $billing = app(EntitlementService::class);
        $this->assertFalse($billing->decide($this->owner, $site, 'products.count')->allowed);

        $plan = BillingPlan::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'local-test', 'category' => 'ecommerce', 'version' => 1,
            'name' => 'Local test', 'active' => true,
        ]);
        DB::table('billing_plan_prices')->insert([
            'plan_id' => $plan->id, 'currency' => 'INR', 'interval' => 'monthly', 'amount_minor' => 129900,
        ]);
        DB::table('billing_plan_features')->insert([
            'plan_id' => $plan->id, 'feature_key' => 'products.count',
            'enabled' => true, 'limit_quantity' => 2,
        ]);
        $subscription = BillingSubscription::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'workspace_id' => $site->workspace_id, 'plan_id' => $plan->id,
            'status' => 'active', 'period_starts_at' => now()->subDay(),
            'period_ends_at' => now()->addMonth(),
        ]);

        $allowed = $billing->decide($this->owner, $site, 'products.count');
        $this->assertTrue($allowed->allowed);
        $this->assertSame(2, $allowed->remaining);
        $this->assertFalse($billing->decide($this->owner, $other, 'products.count')->allowed);
        $this->assertSame(1, $billing->reserve($this->owner, $site, 'products.count', 1, 'product-a')->remaining);
        $this->assertFalse($billing->reserve($this->owner, $site, 'products.count', 1, 'product-a')->allowed);
        $this->assertSame(1, $billing->decide($this->owner, $site, 'products.count')->used);
        $this->assertSame(0, $billing->reserve($this->owner, $site, 'products.count', 1, 'product-b')->remaining);
        $this->assertFalse($billing->reserve($this->owner, $site, 'products.count', 1, 'product-c')->allowed);
        $this->assertSame(2, DB::table('billing_usage_events')->where('workspace_id', $site->workspace_id)->count());
        $this->assertSame(0, $billing->decide($this->owner, $site, 'products.count')->remaining);
        $this->assertFalse($billing->decide($this->owner, $site, 'products.count')->allowed);

        $workspace = Workspace::findOrFail($site->workspace_id);
        $overrides = app(BillingAdminService::class);
        try {
            $overrides->addOverride($this->owner, $workspace, 'products.count', true,
                3, now()->addDay(), 'Temporary testing grant');
            $this->fail('Customer owners must not create billing overrides.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $failure) {
            $this->assertSame(403, $failure->getStatusCode());
        }
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $overrides->addOverride($superAdmin, $workspace, 'products.count', true,
            3, now()->addDay(), 'Temporary testing grant');
        $this->assertSame(1, $billing->decide($this->owner, $site, 'products.count')->remaining);
        $this->assertSame(1, DB::table('billing_admin_overrides')->where('workspace_id', $site->workspace_id)
            ->where('actor_id', $superAdmin->id)->count());
        DB::table('billing_admin_overrides')->where('workspace_id', $site->workspace_id)
            ->update(['expires_at' => now()->subSecond()]);
        $this->assertFalse($billing->decide($this->owner, $site, 'products.count')->allowed);
        $subscription->update(['status' => 'past_due']);
        $this->assertSame('Subscription is not current.', $billing->decide($this->owner, $site, 'products.count')->reason);
        $subscription->update(['status' => 'active', 'period_ends_at' => now()->subMinute()]);
        $this->assertFalse($billing->decide($this->owner, $site, 'products.count')->allowed);

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $billing->decide($outsider, $site, 'products.count');
    }

    public function test_free_subscription_requires_zero_price_and_owner_and_cancellation_is_audited_once(): void
    {
        $site = $this->reserve('free-billing-site');
        $site->update(['status' => 'active']);
        $plan = BillingPlan::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'free-local', 'category' => 'ecommerce', 'version' => 1,
            'name' => 'Free local', 'active' => true,
        ]);
        DB::table('billing_plan_prices')->insert([
            ['plan_id' => $plan->id, 'currency' => 'INR', 'interval' => 'monthly', 'amount_minor' => 0],
            ['plan_id' => $plan->id, 'currency' => 'USD', 'interval' => 'monthly', 'amount_minor' => 100],
        ]);
        $service = app(SubscriptionService::class);
        try {
            $service->startFree($this->owner, $site, $plan->id, 'USD', 'monthly');
            $this->fail('A nonzero price must require checkout.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('plan', $failure->errors());
        }
        $this->assertSame(0, BillingSubscription::count());

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        try {
            $service->startFree($outsider, $site, $plan->id, 'INR', 'monthly');
            $this->fail('Another workspace owner must not activate this site.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $failure) {
            $this->assertSame(403, $failure->getStatusCode());
        }

        $subscription = $service->startFree($this->owner, $site, $plan->id, 'INR', 'monthly');
        $this->assertSame('active', $subscription->status);
        $this->assertSame($site->workspace_id, $subscription->workspace_id);
        try {
            $service->startFree($this->owner, $site, $plan->id, 'INR', 'monthly');
            $this->fail('A second current subscription must be rejected.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('plan', $failure->errors());
        }
        $this->assertSame(1, BillingSubscription::count());
        $service->cancelAtPeriodEnd($this->owner, $site, $subscription);
        $service->cancelAtPeriodEnd($this->owner, $site, $subscription);
        $this->assertNotNull($subscription->refresh()->cancelled_at);
        $this->assertSame('active', $subscription->status);
        $this->assertSame(2, DB::table('billing_subscription_events')
            ->where('subscription_id', $subscription->id)->count());

        $subscription->update([
            'period_starts_at' => now()->subMonth(),
            'period_ends_at' => now()->subMinute(),
        ]);
        $this->artisan('billing:expire-subscriptions')->assertSuccessful();
        $this->assertSame('expired', $subscription->refresh()->status);
        $this->artisan('billing:expire-subscriptions')->assertSuccessful();
        $this->assertSame(3, DB::table('billing_subscription_events')
            ->where('subscription_id', $subscription->id)->count());
    }

    public function test_only_verified_superadmin_can_create_a_versioned_plan_catalog_entry(): void
    {
        $payload = [
            'code' => 'starter', 'name' => 'Starter', 'category' => 'ecommerce',
            'version' => 1, 'active' => 1,
            'prices' => [
                'INR' => ['monthly' => 49900, 'annual' => 499000],
                'USD' => ['monthly' => 900, 'annual' => 9000],
            ],
            'features' => array_map(static fn (string $key): array => [
                'key' => $key,
                'enabled' => $key === 'products.count' ? 1 : 0,
                'limit' => $key === 'products.count' ? 50 : null,
            ], FeatureCatalog::KEYS),
        ];
        $url = route('platform.plans.store');
        $this->actingAs($this->owner)->post($url, $payload)->assertForbidden();
        $this->assertSame(0, BillingPlan::count());

        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($superAdmin)->get(route('platform.plans.create'))->assertOk();
        $this->post($url, $payload)->assertRedirectToRoute('platform.plans.index');
        $plan = BillingPlan::query()->where('code', 'starter')->sole();
        $this->assertSame(1, $plan->version);
        $this->assertSame(4, DB::table('billing_plan_prices')->where('plan_id', $plan->id)->count());
        $this->assertSame(50, (int) DB::table('billing_plan_features')->where('plan_id', $plan->id)
            ->where('feature_key', 'products.count')->value('limit_quantity'));
        $this->post($url, $payload)->assertSessionHasErrors('version');
        $this->assertSame(1, BillingPlan::count());
    }

    public function test_stripe_webhook_requires_signature_and_deduplicates_exact_event(): void
    {
        config(['platform_billing.stripe.webhook_secret' => 'local-stripe-secret']);
        $body = '{"id":"evt_local_1","type":"checkout.session.completed"}';
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, 'local-stripe-secret');
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature];
        $this->call('POST', '/webhooks/platform/stripe', [], [], [], $server, $body)
            ->assertOk()->assertJsonPath('status', 'received');
        $this->call('POST', '/webhooks/platform/stripe', [], [], [], $server, $body)
            ->assertOk()->assertJsonPath('status', 'duplicate');
        $this->call('POST', '/webhooks/platform/stripe', [], [], [], $server, $body.' ')
            ->assertBadRequest();
        $otherBody = '{"id":"evt_local_1","type":"invoice.paid"}';
        $otherSignature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$otherBody, 'local-stripe-secret');
        $this->call('POST', '/webhooks/platform/stripe', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $otherSignature], $otherBody)
            ->assertStatus(409);
        $event = PlatformWebhookEvent::query()->sole();
        $this->assertSame('received', $event->status);
        $this->assertSame($body, \Illuminate\Support\Facades\Crypt::decryptString($event->encrypted_payload));
    }

    public function test_razorpay_webhook_requires_raw_signature_and_event_id(): void
    {
        config(['platform_billing.razorpay.webhook_secret' => 'local-razorpay-secret']);
        $body = '{"event":"subscription.activated","payload":{}}';
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'local-razorpay-secret'),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_local_2',
        ];
        $this->call('POST', '/webhooks/platform/razorpay', [], [], [], $server, $body)
            ->assertOk()->assertJsonPath('status', 'received');
        $this->call('POST', '/webhooks/platform/razorpay', [], [], [], $server, $body)
            ->assertOk()->assertJsonPath('status', 'duplicate');
        $this->call('POST', '/webhooks/platform/razorpay', [], [], [], $server, $body.' ')
            ->assertBadRequest();
        $this->assertSame(1, PlatformWebhookEvent::count());
    }

    public function test_webhook_inbox_denies_missing_secret_and_wrong_host(): void
    {
        config(['platform_billing.stripe.webhook_secret' => null]);
        $body = '{"id":"evt_local_3","type":"invoice.paid"}';
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 'invalid'];
        $this->call('POST', '/webhooks/platform/stripe', [], [], [], $server, $body)
            ->assertServiceUnavailable();
        config(['platform_billing.stripe.webhook_secret' => 'local-stripe-secret']);
        $timestamp = time();
        $server['HTTP_STRIPE_SIGNATURE'] = 't='.$timestamp.',v1='.
            hash_hmac('sha256', $timestamp.'.'.$body, 'local-stripe-secret');
        $this->call('POST', 'http://unknown.example.test/webhooks/platform/stripe',
            [], [], [], $server, $body)->assertNotFound();
        $this->assertSame(0, PlatformWebhookEvent::count());
    }

    public function test_paid_checkout_intent_snapshots_catalog_price_and_workspace(): void
    {
        $site = $this->reserve('checkout-site');
        $site->update(['status' => 'active']);
        $plan = BillingPlan::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'checkout-test', 'category' => 'ecommerce', 'version' => 1,
            'name' => 'Checkout Test', 'active' => true,
        ]);
        DB::table('billing_plan_prices')->insert([
            ['plan_id' => $plan->id, 'currency' => 'INR', 'interval' => 'monthly', 'amount_minor' => 129900],
            ['plan_id' => $plan->id, 'currency' => 'USD', 'interval' => 'monthly', 'amount_minor' => 1999],
        ]);
        $service = app(CheckoutIntentService::class);
        $outsider = User::factory()->create(['role' => 'customer_owner']);
        try {
            $service->prepare($outsider, $site, $plan->id, 'INR', 'monthly');
            $this->fail('Another workspace owner must not prepare checkout.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $failure) {
            $this->assertSame(403, $failure->getStatusCode());
        }

        $intent = $service->prepare($this->owner, $site, $plan->id, 'INR', 'monthly');
        $this->assertSame('razorpay', $intent->provider);
        $this->assertSame(129900, $intent->amount_minor);
        $this->assertSame($site->workspace_id, $intent->workspace_id);
        $this->assertSame('pending', $intent->status);
        $this->assertSame($intent->id, $service->prepare($this->owner, $site, $plan->id, 'INR', 'monthly')->id);
        try {
            $service->prepare($this->owner, $site, $plan->id, 'USD', 'monthly');
            $this->fail('A second checkout must not replace the pending price.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('plan', $failure->errors());
        }
        $this->assertSame(1, BillingCheckoutIntent::count());
    }

    public function test_only_superadmin_can_map_positive_catalog_price_to_currency_provider(): void
    {
        $plan = BillingPlan::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'code' => 'mapping-test', 'category' => 'ecommerce', 'version' => 1,
            'name' => 'Mapping Test', 'active' => true,
        ]);
        DB::table('billing_plan_prices')->insert([
            ['plan_id' => $plan->id, 'currency' => 'INR', 'interval' => 'monthly', 'amount_minor' => 25000],
            ['plan_id' => $plan->id, 'currency' => 'USD', 'interval' => 'monthly', 'amount_minor' => 0],
        ]);
        $service = app(ProviderPriceService::class);
        try {
            $service->add($this->owner, $plan->id, 'INR', 'monthly', 'plan_12345678');
            $this->fail('Only platform superadmins can map gateway prices.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $failure) {
            $this->assertSame(403, $failure->getStatusCode());
        }
        $admin = User::factory()->create(['role' => 'super_admin']);
        $mapping = $service->add($admin, $plan->id, 'INR', 'monthly', 'plan_12345678');
        $this->assertSame('razorpay', $mapping->provider);
        try {
            $service->add($admin, $plan->id, 'USD', 'monthly', 'price_12345678');
            $this->fail('Zero-price plan must not have a paid gateway mapping.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('price', $failure->errors());
        }
        try {
            $service->add($admin, $plan->id, 'INR', 'monthly', 'plan_12345678');
            $this->fail('Duplicate mapping must be rejected.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('price', $failure->errors());
        }
    }

    public function test_owner_publishes_isolated_homepages_from_two_template_categories(): void
    {
        $templates = app(\App\Site\TemplateRegistry::class);
        $this->assertCount(2, $templates->allFor('ecommerce'));
        $this->assertCount(2, $templates->allFor('dynamic_website'));
        $store = $this->reserve('visual-store');
        $studio = $this->reserve('visual-studio', 'dynamic_website');
        (new ProvisionTenant($store->id))->handle();
        (new ProvisionTenant($studio->id))->handle();
        $this->actingAs($this->owner);

        $storeContent = [
            'template_key' => 'ecommerce-modern-store', 'brand_name' => 'North Goods',
            'headline' => 'Everyday things, thoughtfully made',
            'intro' => 'A small independent shop.', 'about' => 'We make useful goods.',
            'contact_email' => 'hello@example.test',
            'accent_token' => 'template', 'show_about' => '1',
        ];
        $storeDesign = 'http://127.0.0.1/sites/'.$store->id.'/design';
        $storePreview = 'http://127.0.0.1/sites/'.$store->id.'/preview';
        $storePublish = 'http://127.0.0.1/sites/'.$store->id.'/publish';
        $studioDesign = 'http://127.0.0.1/sites/'.$studio->id.'/design';
        $studioPublish = 'http://127.0.0.1/sites/'.$studio->id.'/publish';
        $this->get('http://'.$store->platform_host.'/')->assertNotFound();
        $this->put($storeDesign, $storeContent)->assertRedirect();
        $this->get($storePreview)
            ->assertOk()->assertSee('North Goods')->assertSee('noindex,nofollow');
        $this->get('http://'.$store->platform_host.'/')->assertNotFound();
        $this->post($storePublish)->assertRedirect();
        $this->get('http://'.$store->platform_host.'/')
            ->assertOk()->assertSee('Everyday things, thoughtfully made')->assertSee('Catalogue coming soon');

        $changed = $storeContent;
        $changed['headline'] = 'A new draft only';
        $changed['accent_token'] = 'plum';
        $changed['show_about'] = '0';
        $this->put($storeDesign, $changed)->assertRedirect();
        $this->get('http://'.$store->platform_host.'/')->assertDontSee('A new draft only');
        $this->get($storePreview)->assertSee('#623044')->assertDontSee('OUR STORY');
        $this->post($storePublish)->assertRedirect();
        $this->get('http://'.$store->platform_host.'/')->assertSee('A new draft only')->assertDontSee('OUR STORY');

        $studioContent = [
            'template_key' => 'dynamic-creative-portfolio', 'brand_name' => 'Field Studio',
            'headline' => '<script>alert(1)</script> Ideas in motion',
            'intro' => 'Independent creative practice.', 'about' => 'We create useful work.',
            'contact_email' => 'studio@example.test',
            'accent_token' => 'template', 'show_about' => '1',
        ];
        $this->put($studioDesign, $studioContent)->assertRedirect();
        $this->post($studioPublish)->assertRedirect();
        $this->get('http://'.$studio->platform_host.'/')
            ->assertOk()->assertSee('Field Studio')->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('dynamic-creative-portfolio')
            // With no published projects the work section is hidden from visitors...
            ->assertDontSee('id="work"', false);
        // ...and the owner's private preview explains why and links to Projects.
        $this->get('http://127.0.0.1/sites/'.$studio->id.'/preview')
            ->assertOk()->assertSee('Your work will appear here')->assertSee('Add a project');
        $this->get('http://'.$store->platform_host.'/')->assertDontSee('Field Studio');

        $bad = $storeContent;
        $bad['template_key'] = 'dynamic-business-professional';
        $this->put($storeDesign, $bad)
            ->assertSessionHasErrors('template_key');
        $bad = $storeContent;
        $bad['accent_token'] = 'url(javascript:alert(1))';
        $this->put($storeDesign, $bad)->assertSessionHasErrors('accent_token');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($storeDesign)->assertNotFound();
        $this->get($storePreview)->assertNotFound();
    }

    public function test_ecommerce_products_are_published_and_tenant_isolated(): void
    {
        $first = $this->reserve('products-one');
        $second = $this->reserve('products-two');
        (new ProvisionTenant($first->id))->handle();
        (new ProvisionTenant($second->id))->handle();
        $first->refresh();
        $second->refresh();
        $presentation = app(\App\Services\SitePresentationService::class);
        foreach ([$first, $second] as $site) {
            $presentation->save($this->owner, $site, [
                'template_key' => 'ecommerce-modern-store', 'brand_name' => 'Test Store',
                'headline' => 'Our collection', 'intro' => 'Browse our products.',
                'about' => 'Independent shop.', 'contact_email' => 'shop@example.test',
            ]);
            $presentation->publish($this->owner, $site);
        }
        config()->set('session.driver', 'database');
        $this->actingAs($this->owner);
        $firstUrl = 'http://127.0.0.1/sites/'.$first->id.'/products';
        $secondUrl = 'http://127.0.0.1/sites/'.$second->id.'/products';
        $product = [
            'name' => 'Handmade Notebook', 'description' => 'A paper notebook for daily notes.',
            'price' => '499.50', 'stock_quantity' => 4, 'status' => 'published',
        ];
        $this->post($firstUrl, $product)->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertSee('Handmade Notebook')->assertSee('₹499.50');
        $this->get('http://127.0.0.1/sites/'.$first->id.'/preview')
            ->assertSee('http://'.$first->platform_host.'/products/handmade-notebook');
        $this->get('http://'.$first->platform_host.'/products/handmade-notebook')->assertOk()->assertSee('Only 4 left');
        $this->get('http://'.$second->platform_host.'/')->assertDontSee('Handmade Notebook');
        $this->get('http://'.$second->platform_host.'/products/handmade-notebook')->assertNotFound();

        $draft = $product;
        $draft['name'] = 'Private Journal';
        $draft['status'] = 'draft';
        $this->post($firstUrl, $draft)->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertDontSee('Private Journal');
        $this->get('http://'.$first->platform_host.'/products/private-journal')->assertNotFound();

        $productId = app(\App\Repositories\SiteProductRepository::class)->all($first)
            ->firstWhere('slug', 'handmade-notebook')->id;
        $editUrl = $firstUrl.'/'.$productId;
        $this->get($firstUrl.'/'.$productId.'/edit')->assertOk()->assertSee('Handmade Notebook');
        $unpublish = $product;
        $unpublish['status'] = 'draft';
        $this->put($editUrl, $unpublish)->assertRedirect();
        $this->get('http://'.$first->platform_host.'/products/handmade-notebook')->assertNotFound();

        $bad = $product;
        $bad['name'] = 'Invalid Price';
        $bad['price'] = '4.999';
        $this->post($firstUrl, $bad)->assertSessionHasErrors('price');
        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($firstUrl)->assertNotFound();
        $this->post($firstUrl, $product)->assertForbidden();
        $this->put($editUrl, $product)->assertForbidden();
        $this->assertSame(0, app(\App\Repositories\SiteProductRepository::class)->all($second)->count());
    }

    public function test_dynamic_projects_are_published_and_tenant_isolated(): void
    {
        $first = $this->reserve('projects-one', 'dynamic_website');
        $second = $this->reserve('projects-two', 'dynamic_website');
        (new ProvisionTenant($first->id))->handle();
        (new ProvisionTenant($second->id))->handle();
        $first->refresh();
        $second->refresh();
        $presentation = app(\App\Services\SitePresentationService::class);
        foreach ([$first, $second] as $site) {
            $presentation->save($this->owner, $site, [
                'template_key' => 'dynamic-creative-portfolio', 'brand_name' => 'Test Studio',
                'headline' => 'Our work', 'intro' => 'Selected projects.',
                'about' => 'Independent studio.', 'contact_email' => 'studio@example.test',
            ]);
            $presentation->publish($this->owner, $site);
        }
        config()->set('session.driver', 'database');
        $this->actingAs($this->owner);
        $firstUrl = 'http://127.0.0.1/sites/'.$first->id.'/projects';
        $project = [
            'title' => 'A clearer identity', 'summary' => 'Identity and website for a small team.',
            'body' => 'We shaped the structure, language and visual direction.', 'status' => 'published',
        ];
        $this->post($firstUrl, $project)->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertSee('A clearer identity');
        $this->get('http://127.0.0.1/sites/'.$first->id.'/preview')
            ->assertSee('http://'.$first->platform_host.'/work/a-clearer-identity');
        $this->get('http://'.$first->platform_host.'/work/a-clearer-identity')->assertOk()->assertSee($project['body']);
        $this->get('http://'.$second->platform_host.'/')->assertDontSee('A clearer identity');
        $this->get('http://'.$second->platform_host.'/work/a-clearer-identity')->assertNotFound();

        $draft = $project;
        $draft['title'] = 'Private work';
        $draft['status'] = 'draft';
        $this->post($firstUrl, $draft)->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertDontSee('Private work');
        $this->get('http://'.$first->platform_host.'/work/private-work')->assertNotFound();

        $projectId = app(\App\Repositories\SiteProjectRepository::class)->all($first)
            ->firstWhere('slug', 'a-clearer-identity')->id;
        $editUrl = $firstUrl.'/'.$projectId;
        $this->get($firstUrl.'/'.$projectId.'/edit')->assertOk()->assertSee('A clearer identity');
        $unpublish = $project;
        $unpublish['status'] = 'draft';
        $this->put($editUrl, $unpublish)->assertRedirect();
        $this->get('http://'.$first->platform_host.'/work/a-clearer-identity')->assertNotFound();

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($firstUrl)->assertNotFound();
        $this->post($firstUrl, $project)->assertForbidden();
        $this->put($editUrl, $project)->assertForbidden();
        $this->assertSame(0, app(\App\Repositories\SiteProjectRepository::class)->all($second)->count());
    }

    public function test_hero_image_is_optimised_and_focal_point_and_accent_render_in_preview_and_published(): void
    {
        if (! \extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image processing.');
        }
        Storage::fake('public');
        $store = $this->reserve('focus-store');
        (new ProvisionTenant($store->id))->handle();
        $this->actingAs($this->owner);

        $hero = imagecreatetruecolor(2400, 1800);
        imagefilledrectangle($hero, 0, 0, 2400, 1800, imagecolorallocate($hero, 20, 90, 70));
        ob_start();
        imagejpeg($hero, null, 90);
        $heroBytes = (string) ob_get_clean();
        imagedestroy($hero);

        $design = 'http://127.0.0.1/sites/'.$store->id.'/design';
        $payload = [
            'template_key' => 'ecommerce-modern-store', 'brand_name' => 'Focus Goods',
            'headline' => 'Framed just right', 'intro' => 'A shop.', 'about' => 'About us.',
            'contact_email' => 'hello@example.test', 'accent_token' => 'sunset', 'show_about' => '1',
            'hero_focus_x' => '20', 'hero_focus_y' => '80',
            'hero_image' => UploadedFile::fake()->createWithContent('hero.jpg', $heroBytes),
        ];
        $this->put($design, $payload)->assertRedirect();

        // Upload was re-encoded to WebP and the focal point persisted on the draft.
        // (On-disk byte/dimension checks live in ImageProcessorTest, which runs
        // without the filesystem tenancy bootstrapper rebinding the public disk.)
        $stored = $this->presentationDraft($store);
        $this->assertArrayHasKey('hero_image_path', $stored);
        $this->assertStringEndsWith('.webp', $stored['hero_image_path']);
        $this->assertSame(20, $stored['hero_focus_x']);
        $this->assertSame(80, $stored['hero_focus_y']);

        $this->get('http://127.0.0.1/sites/'.$store->id.'/preview')
            ->assertOk()
            ->assertSee('object-position:20% 80%', false)
            ->assertSee('#a23b1e', false);

        $this->post('http://127.0.0.1/sites/'.$store->id.'/publish')->assertRedirect();
        $this->get('http://'.$store->platform_host.'/')
            ->assertOk()
            ->assertSee('object-position:20% 80%', false)
            ->assertSee('#a23b1e', false);
    }

    private function presentationDraft(Tenant $site): array
    {
        return app(\App\Repositories\SitePresentationRepository::class)->read($site)['draft'] ?? [];
    }

    public function test_template_preview_returns_to_the_editor_only_for_a_site_the_user_manages(): void
    {
        $site = $this->reserve('ribbon-site', 'dynamic_website');
        (new ProvisionTenant($site->id))->handle();
        $url = route('templates.preview', ['key' => 'dynamic-creative-portfolio', 'from' => 'editor', 'site' => $site->id]);
        $this->actingAs($this->owner)->get($url)
            ->assertOk()->assertSee('Switch to this template')->assertSee('Back to the editor')
            ->assertSee(route('sites.design', ['tenantId' => $site->id, 'template' => 'dynamic-creative-portfolio']), false);
        // A store template cannot be switched onto a website, so the ribbon falls back to onboarding.
        $this->get(route('templates.preview', ['key' => 'ecommerce-modern-store', 'from' => 'editor', 'site' => $site->id]))
            ->assertOk()->assertSee('Back to templates')->assertDontSee('Switch to this template');
        $other = User::factory()->create(['role' => 'admin']);
        $this->actingAs($other)->get($url)
            ->assertOk()->assertSee('Back to templates')->assertDontSee($site->id);
    }

    private function reserve(string $slug, string $type = 'ecommerce'): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Same display name', 'domain' => $slug, 'schema_name' => 'public', 'owner_id' => 0,
        ], $type);
        $this->assertSame($this->owner->id, $tenant->owner_id);
        $this->assertSame(Tenant::schemaFor($tenant->id), $tenant->database()->getName());
        $this->schemas[] = $tenant->schema_name;

        return $tenant;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Billing\PlanLimits;
use App\Services\Billing\UsageMeter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Tests\TestCase;

/**
 * Plan limits that are counted inside a site: products and pictures, and the one site that is free. Runs against a
 * disposable PostgreSQL schema (set PROVISIONING_TEST_DATABASE). The other limits are in Inventory\PlanLimitsTest.
 */
final class PlanLimitsSiteTest extends TestCase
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
        $schema = 'limits_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->withoutVite();
        Storage::fake('public');
        $this->owner = User::factory()->create(['role' => 'customer_owner', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001']);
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

    private function free(array $over = []): void
    {
        config(['platform_billing.free' => $over + $this->freeAllowance()]);
    }

    private function start(string $name): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('buildecommerce'), ['store_name' => $name, 'domain' => Str::slug($name), 'template_key' => 'ecommerce-modern-store']);
    }

    private function newest(): Tenant
    {
        $site = Tenant::query()->latest('created_at')->firstOrFail();
        $this->schemas[] = $site->schema_name;
        (new ProvisionTenant($site->id))->handle();

        return $site->refresh();
    }

    private function plan(Tenant $site, array $features): void
    {
        $this->planFor($site->workspace_id, $features);
    }

    private function planFor(string $workspace, array $features): void
    {
        $plan = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $plan, 'code' => 'p-'.Str::lower(Str::random(8)), 'name' => 'Plan', 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($features as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        DB::table('billing_subscriptions')->where('workspace_id', $workspace)->delete();
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'plan_id' => $plan, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_one_site_is_free_and_the_next_needs_a_plan(): void
    {
        $this->free();
        $this->get(route('makecommerce'))->assertOk()->assertSee('Create site')->assertDontSee('First fix');
        $this->start('Loom One')->assertSessionHasNoErrors()->assertRedirect();
        $first = $this->newest();
        $this->assertSame('active', $first->status);

        $this->get(route('makecommerce'))->assertOk()->assertSee('You can have 1 site without a plan. Choose a plan, then you can start another one.')->assertDontSee('>Create site<', false);
        $this->start('Loom Two')->assertSessionHasErrors('plan');
        $this->assertSame([1, 1], [Tenant::query()->count(), DB::table('workspaces')->count()]);

        $this->plan($first, ['products.count' => 250]);
        $this->start('Loom Two')->assertSessionHasNoErrors();
        $this->assertSame(2, Tenant::query()->count());
    }

    public function test_a_plan_can_come_first_and_the_site_joins_it(): void
    {
        $this->free();
        $account = app(Accounts::class)->of($this->owner)->id;
        $this->planFor($account, ['sites.count' => 2, 'products.count' => 250, 'ai.assistants' => 1]);
        $this->start('Loom One')->assertSessionHasNoErrors();
        $this->start('Loom Two')->assertSessionHasNoErrors();
        $this->start('Loom Three')->assertSessionHasErrors(['plan' => 'Your plan includes 2 sites, and you have 2. Change the plan, then you can start another one.']);
        $this->assertSame([2, [$account]], [Tenant::query()->count(), Tenant::query()->pluck('workspace_id')->unique()->values()->all()]);
        $this->assertSame(250, app(PlanLimits::class)->limit($account, 'products.count'));
    }

    public function test_products_stop_at_the_limit_and_those_that_are_there_stay(): void
    {
        $this->free(['products.count' => 1]); // A plan never allows less than what is free.
        $this->start('Loom Shop')->assertSessionHasNoErrors();
        $site = $this->newest();
        $limits = app(PlanLimits::class);
        $most = $limits->used($site->workspace_id, 'products.count') + 2;
        $url = self::APP.'/sites/'.$site->id.'/products';
        $form = static fn (string $name): array => ['name' => $name, 'description' => 'Soft cotton.', 'price' => '499', 'status' => 'draft', 'stock_quantity' => 3];
        $this->plan($site, ['products.count' => $most, 'storage.media_bytes' => null]);

        $this->get($url.'/create')->assertOk()->assertDontSee('First fix');
        $this->post($url, $form('Indigo kurta'))->assertSessionHasNoErrors();
        $this->post($url, $form('Cotton kurta'))->assertSessionHasNoErrors();
        $this->get($url.'/create')->assertOk()->assertSee('The plan includes '.$most.' products, and you have '.$most.'.')->assertSee('See plans');
        $this->post($url, $form('Linen kurta'))->assertSessionHasErrors('name');
        $this->assertSame($most, $limits->used($site->workspace_id, 'products.count'));

        // A smaller plan takes nothing away, and what is there can still be changed.
        $this->plan($site, ['products.count' => 1]);
        $id = \App\Support\TenantScope::run($site, static fn () => \App\Models\SiteProduct::query()->where('name', 'Indigo kurta')->value('id'));
        $this->put($url.'/'.$id, $form('Indigo kurta long'))->assertSessionHasNoErrors();
        $this->assertSame($most, $limits->used($site->workspace_id, 'products.count'));

        $products = collect(app(UsageMeter::class)->rows($site->workspace_id, DB::table('billing_subscriptions')->value('plan_id')))->flatten(1)->firstWhere('key', 'products.count');
        $this->assertSame([(string) $most, '1', 100], [$products['shown_used'], $products['shown_limit'], $products['percent']]);
    }

    public function test_pictures_stop_when_the_storage_is_full_and_leave_no_files_behind(): void
    {
        $this->free(['storage.media_bytes' => 1]);
        $this->start('Loom Shop')->assertSessionHasNoErrors();
        $site = $this->newest();
        $limits = app(PlanLimits::class);
        $upload = fn () => $this->postJson(self::APP.'/sites/'.$site->id.'/media', ['file' => UploadedFile::fake()->image('kurta.jpg', 900, 900)]);
        $before = $limits->used($site->workspace_id, 'storage.media_bytes');
        config(['platform_billing.free' => ['storage.media_bytes' => null] + config('platform_billing.free')]);
        $upload()->assertSuccessful();
        config(['platform_billing.free' => ['storage.media_bytes' => 1] + config('platform_billing.free')]);
        $one = $limits->used($site->workspace_id, 'storage.media_bytes') - $before;
        $this->assertGreaterThan(0, $one);
        $files = count(Storage::disk('public')->allFiles());

        // Room for less than one more picture: how large it is, is only known after it is read.
        $this->plan($site, ['storage.media_bytes' => $before + $one + 1]);
        $upload()->assertUnprocessable()->assertJsonValidationErrors('file')->assertSee('is left');
        $this->plan($site, ['storage.media_bytes' => $before + $one]);
        $upload()->assertUnprocessable()->assertSee('that is full');
        $this->assertSame([$before + $one, $files], [$limits->used($site->workspace_id, 'storage.media_bytes'), count(Storage::disk('public')->allFiles())]);

        $this->plan($site, ['storage.media_bytes' => null]);
        $upload()->assertSuccessful();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Events\InitializingTenancy;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Tests\TestCase;

class TenantRuntimeAccessTest extends TestCase
{
    private User $owner;
    private string $schema;

    protected function setUp(): void
    {
        parent::setUp();

        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database || ! str_ends_with($database, '_test')) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to a disposable PostgreSQL database ending in _test.');
        }
        $this->assertSame($database, DB::scalar('select current_database()'));
        $this->schema = 'runtime_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$this->schema);
        DB::statement('set search_path to '.$this->schema);
        config([
            'database.default' => 'runtime_test',
            'database.connections.runtime_test' => config('database.connections.pgsql'),
            'database.connections.runtime_test.search_path' => $this->schema,
            'tenancy.database.central_connection' => 'runtime_test',
            'tenancy.central_domains' => ['central.example.test'],
            'tenancy.bootstrappers' => [FilesystemTenancyBootstrapper::class],
        ]);
        $this->artisan('migrate', ['--database' => 'runtime_test', '--force' => true])->assertSuccessful();
        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'City', 'state' => 'State',
            'country' => 'Country', 'postal_code' => '12345',
        ]);
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            DB::statement('set search_path to public');
            if (isset($this->schema)) {
                DB::statement('drop schema if exists '.$this->schema.' cascade');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function mappedTenant(string $host, ?string $status): Tenant
    {
        $workspace = Workspace::create([
            'id' => (string) Str::uuid(),
            'owner_id' => $this->owner->id,
            'name' => 'Runtime test site',
        ]);
        DB::table('workspace_memberships')->insert([
            'workspace_id' => $workspace->id,
            'user_id' => $this->owner->id,
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant = new Tenant([
            'id' => (string) Str::uuid(),
            'owner_id' => $this->owner->id,
            'workspace_id' => $workspace->id,
            'status' => $status,
        ]);
        $tenant->saveQuietly();
        \App\Support\SiteMembers::put($tenant, $this->owner->id, 'owner');
        $tenant->domains()->create(['domain' => $host]);

        return $tenant;
    }

    public function test_central_and_unknown_hosts_cannot_initialize_tenancy(): void
    {
        $this->mappedTenant('central.example.test', 'active');
        Event::fake([InitializingTenancy::class]);

        foreach (['central.example.test', 'unknown.example.test'] as $host) {
            $this->get("http://{$host}/tenancy/assets/logo.txt")->assertNotFound();
        }

        Event::assertNotDispatched(InitializingTenancy::class);
        $this->assertNull(DomainTenantResolver::$currentDomain);
    }

    public static function inactiveStates(): array
    {
        return [['provisioning'], ['provisioning_failed'], ['suspended'], [null], ['unknown']];
    }

    #[DataProvider('inactiveStates')]
    public function test_inactive_sites_are_denied_before_bootstrapping(?string $status): void
    {
        $tenant = $this->mappedTenant('store.example.test', $status);
        Event::fake([InitializingTenancy::class]);

        // A site that is taken offline says so; the others do not exist for a visitor.
        $this->get('http://store.example.test/tenancy/assets/logo.txt')->assertStatus($status === 'suspended' ? 503 : 404);

        Event::assertNotDispatched(InitializingTenancy::class);
        $this->assertNull(DomainTenantResolver::$currentDomain);
        $this->assertFalse(Gate::forUser($this->owner)->allows('manage', $tenant));
    }

    public function test_active_asset_is_tenant_scoped_and_suspension_takes_effect_on_next_request(): void
    {
        $tenant = $this->mappedTenant('store.example.test', 'active');
        $root = storage_path('framework/testing/runtime-'.$tenant->id);
        $file = $root.'/tenant'.$tenant->id.'/app/public/logo.txt';

        try {
            File::ensureDirectoryExists(dirname($file));
            File::put($file, 'Tenant asset');
            $this->app->useStoragePath($root);

            $url = 'http://store.example.test/tenancy/assets/logo.txt';
            $response = $this->get($url)->assertOk();
            $this->assertSame(realpath($file), $response->baseResponse->getFile()->getRealPath());
            $this->assertFalse(tenancy()->initialized);
            $this->assertNull(DomainTenantResolver::$currentDomain);
            $this->assertSame($root, storage_path());

            DB::table('tenants')->where('id', $tenant->id)->update(['status' => 'suspended']);
            $this->get($url)->assertStatus(503);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_only_the_owning_admin_can_manage_an_active_tenant(): void
    {
        $tenant = $this->mappedTenant('store.example.test', 'active');
        $otherOwner = User::factory()->make(['id' => $this->owner->id + 1, 'role' => 'admin']);

        $this->assertTrue(Gate::forUser($this->owner)->allows('manage', $tenant));
        $this->assertFalse(Gate::forUser($otherOwner)->allows('manage', $tenant));
        $this->assertFalse(Gate::forUser(null)->allows('manage', $tenant));
    }

    public function test_runtime_context_is_reverted_when_a_request_fails(): void
    {
        $this->mappedTenant('store.example.test', 'active');
        $root = storage_path();
        Event::listen(\Stancl\Tenancy\Events\TenancyBootstrapped::class, static function () {
            throw new \RuntimeException('Simulated bootstrap failure');
        });

        $this->get('http://store.example.test/tenancy/assets/logo.txt')->assertServerError();

        $this->assertFalse(tenancy()->initialized);
        $this->assertNull(tenancy()->tenant);
        $this->assertNull(DomainTenantResolver::$currentDomain);
        $this->assertSame($root, storage_path());
    }
}

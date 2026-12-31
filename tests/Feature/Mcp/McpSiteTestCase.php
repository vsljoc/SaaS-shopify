<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Models\Tenant;
use App\Models\User;
use App\Platform\ToolCatalog;
use App\Services\Calendar\Webhooks;
use App\Services\ToolSwitches;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\Concerns\CallsMcp;
use Tests\TestCase;

/** Real sites on the disposable PostgreSQL database, built and edited through POST /mcp only. */
abstract class McpSiteTestCase extends TestCase
{
    use CallsMcp;

    protected array $schemas = [];

    protected User $owner;

    protected User $other;

    private string $diskRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $address = ['role' => 'customer_owner', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456'];
        $this->owner = User::factory()->create(['email' => 'owner@brand.test'] + $address);
        $this->other = User::factory()->create(['email' => 'other@brand.test'] + $address);
        $this->diskRoot = storage_path('framework/testing/disks/mcp-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
        app(ToolSwitches::class)->save(ToolCatalog::keys(), ToolCatalog::keys(), $this->owner->id);
        Queue::fake([ProvisionTenant::class]);
        Webhooks::$resolver = static fn (string $host): array => ['93.184.216.34'];
        $picture = imagecreatetruecolor(60, 40);
        ob_start();
        imagepng($picture);
        $png = ob_get_clean();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);
    }

    protected function tearDown(): void
    {
        Webhooks::$resolver = null;
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if ($this->diskRoot !== '') {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function site(User $owner, string $address, string $kind = 'dynamic_website'): Tenant
    {
        return $this->provision(app(TenantServiceInterface::class)->createTenant($owner, ['store_name' => 'Brand', 'domain' => $address], $kind)->id);
    }

    protected function provision(string $id): Tenant
    {
        $this->schemas[] = Tenant::query()->findOrFail($id)->schema_name;
        (new ProvisionTenant($id))->handle();

        return Tenant::query()->findOrFail($id);
    }

    protected function inTenant(Tenant $site, callable $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    /** What a visitor sees. */
    protected function live(Tenant $site, string $path = '/'): string
    {
        app()->forgetScopedInstances();

        return $this->get('http://'.$site->platform_host.$path)->getContent();
    }
}

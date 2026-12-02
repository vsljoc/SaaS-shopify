<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Tests\TestCase;

class TenantRuntimeScopeTest extends TestCase
{
    public function test_same_keys_paths_and_queue_operations_are_scoped_by_runtime(): void
    {
        $shared = new Repository(new ArrayStore);
        config([
            'tenancy.bootstrappers' => [CacheTenancyBootstrapper::class, FilesystemTenancyBootstrapper::class],
            'cache.default' => 'shared-test',
            'cache.stores.shared-test.driver' => 'shared-test',
        ]);
        $centralPath = Storage::disk('local')->path('invoice.pdf');
        $queue = app(QueueTenancyBootstrapper::class);
        $paths = [];
        try {
            foreach (['alpha', 'beta', 'alpha'] as $index => $id) {
                tenancy()->initialize(new Tenant(['id' => $id]));
                // Each tenant manager resolves the same underlying store.
                Cache::extend('shared-test', fn () => $shared);
                $this->assertSame($index === 2 ? 'alpha' : null, Cache::get('invoice'));
                Cache::put('invoice', $id);
                $path = Storage::disk('local')->path('invoice.pdf');
                $this->assertNotSame($centralPath, $path);
                if (isset($paths[$id])) {
                    $this->assertSame($paths[$id], $path);
                }
                $paths[$id] = $path;
                $this->assertSame($id, $queue->getPayload('database')['tenant_id']);
                $this->assertSame([], $queue->getPayload('provisioning'));
            }
        } finally {
            tenancy()->end();
        }
        $this->assertNotSame($paths['alpha'], $paths['beta']);
        $this->assertSame($centralPath, Storage::disk('local')->path('invoice.pdf'));
        $this->assertSame([], $queue->getPayload('database'));
    }
}

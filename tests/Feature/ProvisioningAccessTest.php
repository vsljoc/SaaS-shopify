<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\TemplateGalleryService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Tanent\Http\Requests\Tenant\TenantRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProvisioningAccessTest extends TestCase
{
    public static function endpoints(): array
    {
        return [
            'commerce form' => ['GET', '/make-commerce'],
            'website form' => ['GET', '/make-website'],
            'commerce submission' => ['POST', '/build-ecommerce'],
            'website submission' => ['POST', '/build-website'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_authentication_is_required(string $method, string $path): void
    {
        $this->call($method, $path)->assertRedirectToRoute('login');
        $this->json($method, $path)->assertUnauthorized();
    }

    #[DataProvider('endpoints')]
    public function test_only_verified_store_owners_pass_authorization(string $method, string $path): void
    {
        foreach (['guest', 'super_admin', 'unknown'] as $role) {
            $this->actingAs(User::factory()->make(['role' => $role]));
            $this->json($method, $path, ['role' => 'admin'])->assertForbidden();
        }

        $this->actingAs(User::factory()->unverified()->make(['role' => 'admin']));
        $this->json($method, $path)->assertForbidden();

        $this->actingAs(User::factory()->make(['role' => 'admin']));
        if ($method === 'GET') {
            $gallery = \Mockery::mock(TemplateGalleryService::class);
            $gallery->shouldReceive('page')->once()->with($path === '/make-commerce' ? 'ecommerce' : 'dynamic_website', '', '')
                ->andReturn([
                    'templates' => new LengthAwarePaginator([], 0, 12),
                    'categories' => new Collection(), 'selectedCategory' => null, 'search' => '',
                ]);
            $this->app->instance(TemplateGalleryService::class, $gallery);
            $this->get($path)->assertOk()->assertViewIs('tanent::tenant.make-store');
        } else {
            $this->postJson($path)->assertUnprocessable()->assertJsonValidationErrors(['store_name', 'domain']);
        }
    }

    #[DataProvider('endpoints')]
    public function test_provisioning_is_unavailable_on_other_hosts(string $method, string $path): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->json($method, 'http://tenant.example.test'.$path)->assertNotFound();
    }

    public function test_form_request_independently_checks_the_provisioning_ability(): void
    {
        $request = new TenantRequest();
        $request->setUserResolver(fn () => null);
        $this->assertFalse($request->authorize());

        foreach (['guest' => false, 'super_admin' => false, 'admin' => true] as $role => $allowed) {
            $user = User::factory()->make(['role' => $role]);
            $request->setUserResolver(fn () => $user);
            $this->assertSame($allowed, $request->authorize());
        }
    }
}

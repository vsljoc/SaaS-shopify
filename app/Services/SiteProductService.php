<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SiteProductRepository;
use Illuminate\Database\Eloquent\Collection;

class SiteProductService
{
    public function __construct(private readonly SiteProductRepository $products) {}

    public function all(User $actor, Tenant $site): Collection
    {
        $this->authorize($actor, $site);
        return $this->products->all($site);
    }

    public function create(User $actor, Tenant $site, array $data): SiteProduct
    {
        $this->authorize($actor, $site);
        return $this->products->create($site, $data);
    }

    public function find(User $actor, Tenant $site, int $productId): SiteProduct
    {
        $this->authorize($actor, $site);
        return $this->products->find($site, $productId);
    }

    public function update(User $actor, Tenant $site, int $productId, array $data): SiteProduct
    {
        $this->authorize($actor, $site);
        return $this->products->update($site, $productId, $data);
    }

    /** For pages that show no product data yet (the empty create form). */
    public function ensureCanManage(User $actor, Tenant $site): void
    {
        $this->authorize($actor, $site);
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce' && $actor->can('manage', $site), 404);
    }
}

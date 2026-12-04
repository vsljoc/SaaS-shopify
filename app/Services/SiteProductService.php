<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Requests\SiteProductRequest;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SiteProductRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;

/** The catalogue admin's products: list with filters, the form's data, create and update. */
class SiteProductService
{
    public function __construct(
        private readonly SiteProductRepository $products,
        private readonly SiteMediaService $media,
    ) {}

    public function all(User $actor, Tenant $site): Collection
    {
        $this->authorize($actor, $site);

        return $this->products->all($site);
    }

    /** @param array{q?: string, status?: string, category?: int, stock?: string} $filters */
    public function list(User $actor, Tenant $site, array $filters, int $page): array
    {
        $this->authorize($actor, $site);

        return $this->products->paginate($site, $filters, $page);
    }

    /** @param list<int> $mediaIds pictures in the old input of a form that came back with errors */
    public function form(User $actor, Tenant $site, ?int $productId, array $mediaIds = []): array
    {
        $this->authorize($actor, $site);

        return $this->products->formData($site, $productId, $mediaIds);
    }

    public function find(User $actor, Tenant $site, int $productId): SiteProduct
    {
        $this->authorize($actor, $site);

        return $this->products->find($site, $productId);
    }

    /**
     * @param  list<UploadedFile>  $uploads  pictures chosen in the form without the media library
     * @return array{product: SiteProduct, review: bool}
     */
    public function create(User $actor, Tenant $site, array $data, array $uploads = []): array
    {
        $this->authorize($actor, $site);

        return $this->products->save($site, null, $this->withUploads($actor, $site, $data, $uploads));
    }

    /** @return array{product: SiteProduct, review: bool} */
    public function update(User $actor, Tenant $site, int $productId, array $data, array $uploads = []): array
    {
        $this->authorize($actor, $site);
        $this->products->find($site, $productId);

        return $this->products->save($site, $productId, $this->withUploads($actor, $site, $data, $uploads));
    }

    /** For pages that show no product data yet. */
    public function ensureCanManage(User $actor, Tenant $site): void
    {
        $this->authorize($actor, $site);
    }

    /** Uploads go to the media library first (outside the tenant context), then join the gallery. */
    private function withUploads(User $actor, Tenant $site, array $data, array $uploads): array
    {
        foreach ($uploads as $file) {
            if (count($data['images'] ?? []) >= SiteProductRequest::MAX_IMAGES) {
                break;
            }
            $item = $this->media->upload($actor, $site, $file);
            $data['images'][] = ['media_id' => (int) $item['id'], 'alt' => ''];
            $data['sent']['gallery'] = true;
        }

        return $data;
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce' && $actor->can('manage', $site), 404);
    }
}

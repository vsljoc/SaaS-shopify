<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SiteCollection;
use App\Models\User;
use App\Repositories\SiteCollectionRepository;
use Illuminate\Http\UploadedFile;

/** Collections in the admin: list, form data, create, edit (with the ordered products), delete. */
class SiteCollectionService
{
    public function __construct(
        private readonly SiteCollectionRepository $collections,
        private readonly SiteMediaService $media,
    ) {}

    public function list(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);

        return $this->collections->list($site);
    }

    /**
     * @param  ?list<int>  $productIds  products in the old input of a form that came back with errors
     * @param  list<int>  $mediaIds
     */
    public function form(User $actor, Tenant $site, ?int $collectionId, ?array $productIds = null, array $mediaIds = []): array
    {
        $this->authorize($actor, $site);
        $found = $collectionId !== null ? $this->collections->find($site, $collectionId) : null;
        $products = $productIds !== null ? $this->collections->productRows($site, $productIds) : ($found['products'] ?? []);
        $media = $mediaIds === [] ? [] : $this->collections->mediaSummaries($site, $mediaIds);

        return ['found' => $found, 'products' => $products, 'media' => ($found['media'] ?? []) + $media];
    }

    public function create(User $actor, Tenant $site, array $data, ?UploadedFile $image = null): SiteCollection
    {
        $this->authorize($actor, $site);

        return $this->collections->create($site, $this->withUpload($actor, $site, $data, $image));
    }

    public function update(User $actor, Tenant $site, int $collectionId, array $data, ?UploadedFile $image = null): SiteCollection
    {
        $this->authorize($actor, $site);

        return $this->collections->update($site, $collectionId, $this->withUpload($actor, $site, $data, $image));
    }

    public function delete(User $actor, Tenant $site, int $collectionId): string
    {
        $this->authorize($actor, $site);

        return $this->collections->delete($site, $collectionId);
    }

    private function withUpload(User $actor, Tenant $site, array $data, ?UploadedFile $image): array
    {
        if ($image !== null) {
            $data['image_media_id'] = (int) $this->media->upload($actor, $site, $image)['id'];
        }

        return $data;
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce' && $actor->can('manage', $site), 404);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SiteCategory;
use App\Models\User;
use App\Repositories\SiteCategoryRepository;
use Illuminate\Http\UploadedFile;

/** The store's category tree in the admin: list, form data, create, edit, reorder, delete. */
class SiteCategoryService
{
    public function __construct(
        private readonly SiteCategoryRepository $categories,
        private readonly SiteMediaService $media,
    ) {}

    public function tree(User $actor, Tenant $site): array
    {
        $this->authorize($actor, $site);

        return $this->categories->tree($site);
    }

    /** @param list<int> $mediaIds pictures in the old input of a form that came back with errors */
    public function form(User $actor, Tenant $site, ?int $categoryId, array $mediaIds = []): array
    {
        $this->authorize($actor, $site);
        $found = $categoryId !== null ? $this->categories->find($site, $categoryId) : null;
        $media = $mediaIds === [] ? [] : $this->categories->mediaSummaries($site, $mediaIds);

        return [
            'found' => $found,
            'tree' => $this->categories->tree($site, false),
            'media' => ($found['media'] ?? []) + $media,
        ];
    }

    /** @param array<string, ?UploadedFile> $uploads field => file (image_media_id, banner_media_id) */
    public function create(User $actor, Tenant $site, array $data, array $uploads = []): SiteCategory
    {
        $this->authorize($actor, $site);

        return $this->categories->create($site, $this->withUploads($actor, $site, $data, $uploads));
    }

    public function update(User $actor, Tenant $site, int $categoryId, array $data, array $uploads = []): SiteCategory
    {
        $this->authorize($actor, $site);

        return $this->categories->update($site, $categoryId, $this->withUploads($actor, $site, $data, $uploads));
    }

    public function move(User $actor, Tenant $site, int $categoryId, string $direction): bool
    {
        $this->authorize($actor, $site);

        return $this->categories->move($site, $categoryId, $direction);
    }

    /** @return array{name: string, products: int, moved_to: ?string} */
    public function delete(User $actor, Tenant $site, int $categoryId, ?int $moveTo): array
    {
        $this->authorize($actor, $site);

        return $this->categories->delete($site, $categoryId, $moveTo);
    }

    private function withUploads(User $actor, Tenant $site, array $data, array $uploads): array
    {
        foreach ($uploads as $field => $file) {
            if ($file instanceof UploadedFile) {
                $data[$field] = (int) $this->media->upload($actor, $site, $file)['id'];
            }
        }

        return $data;
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce' && $actor->can('manage', $site), 404);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\User;
use App\Repositories\SiteMediaRepository;
use App\Repositories\SiteThemeRepository;
use App\Services\Billing\PlanLimits;
use App\Support\MediaImageProcessor;
use App\Support\SiteAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * The site's picture library. Files are processed and written to the central public disk BEFORE
 * tenancy starts (the filesystem bootstrapper re-roots the public disk inside a tenant) and
 * deleted after it ends; only the rows live in the tenant schema.
 */
class SiteMediaService
{
    public function __construct(
        private readonly SiteMediaRepository $media,
        private readonly SiteThemeRepository $themes,
        private readonly MediaImageProcessor $images,
        private readonly PlanLimits $limits,
    ) {}

    public static function directory(Tenant $site): string
    {
        return 'sites/'.$site->getKey().'/media';
    }

    /** @return array{data: list<array>, next: ?int} */
    public function list(User $actor, Tenant $site, int $page = 1): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $paginator = $this->media->page($site, $page);

        return [
            'data' => array_map(fn (SiteMedia $m): array => $this->item($m), $paginator->items()),
            'next' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
        ];
    }

    public function upload(User $actor, Tenant $site, UploadedFile $file): array
    {
        return $this->store($actor, $site, (string) @file_get_contents($file->getRealPath()), $file->getClientOriginalName());
    }

    /** Adds a picture from its bytes; anything that is not a picture is refused. */
    public function store(User $actor, Tenant $site, string $raw, string $name, string $alt = ''): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $this->assertCentral();
        $this->limits->need((string) $site->workspace_id, 'storage.media_bytes', 'file');
        $stored = $this->images->storeResponsive($raw, self::directory($site));
        if ($stored === null) {
            throw ValidationException::withMessages(['file' => 'We could not read this picture. Choose a JPG, PNG or WebP file.']);
        }
        try {
            // How large it is, is only known now.
            $media = $this->limits->adding((string) $site->workspace_id, 'storage.media_bytes', 'file', fn (): SiteMedia => $this->media->create($site, $stored + ['alt' => mb_substr($alt, 0, 200), 'name' => SiteMedia::cleanName($name), 'uploaded_by' => (int) $actor->getKey()]), $stored['bytes']);
        } catch (Throwable $failure) {
            Storage::disk('public')->delete(array_values($stored['widths']));
            throw $failure;
        }

        return $this->item($media);
    }

    public function updateAlt(User $actor, Tenant $site, int $mediaId, string $alt): array
    {
        SiteAccess::authorizeManage($actor, $site);

        return $this->item($this->media->updateAlt($site, $mediaId, trim((string) preg_replace('/\s+/u', ' ', $alt))));
    }

    /**
     * Deletes the picture and its files, unless a page or the header/footer uses it.
     *
     * @return array{deleted: bool, used_on: list<string>}
     */
    public function delete(User $actor, Tenant $site, int $mediaId): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $this->assertCentral();
        $result = $this->media->deleteUnlessUsed($site, $mediaId, $this->themes);
        if ($result['deleted']) {
            Storage::disk('public')->delete($result['files']);
        }

        return ['deleted' => $result['deleted'], 'used_on' => $result['used_on']];
    }

    /**
     * Brings an old upload (a path on the central public disk, e.g. a logo from the old design
     * screen) into the media library. Repeat imports of the same file return the same media id.
     * Console and conversion use only; no authorisation.
     */
    public function importFromPublicDisk(Tenant $site, string $path, string $alt = ''): ?int
    {
        $this->assertCentral();
        $name = 'import-'.substr(hash('sha256', $path), 0, 20);
        $existing = $this->media->findByPathPrefix($site, self::directory($site).'/'.$name.'-');
        if ($existing) {
            return $existing->id;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }
        $stored = $this->images->storeResponsive((string) $disk->get($path), self::directory($site), $name);
        if ($stored === null) {
            return null;
        }

        return $this->media->create($site, $stored + ['alt' => mb_substr($alt, 0, 200), 'name' => SiteMedia::cleanName($path), 'uploaded_by' => null])->id;
    }

    /** What the editor's media library shows for one picture. */
    public function item(SiteMedia $media): array
    {
        return $media->summary();
    }

    private function assertCentral(): void
    {
        if (tenancy()->initialized) {
            throw new LogicException('Media files must be written outside the tenant context.');
        }
    }
}

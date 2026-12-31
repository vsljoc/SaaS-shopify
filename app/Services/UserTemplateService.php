<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTemplate;
use App\Site\PageSlugs;
use App\Site\PortablePreset;
use App\Site\Sections\Field;
use App\Site\Sections\SectionValidator;
use App\Site\SectionWalker;
use App\Site\SitePresets;
use App\Site\SiteRenderContextFactory;
use App\Site\TemplateAssets;
use App\Site\TemplateRegistry;
use App\Support\MediaImageProcessor;
use App\Support\SiteAccess;
use App\Support\TenantScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Templates people make for themselves (design/notes/MCP.md): copied from the gallery, from another one of their own
 * or from one of their sites, or started empty. Only the owner can see, use, change or delete one, and they never
 * show up in the gallery.
 *
 * The document has the shape of a gallery template's preset: page links name the page by its address ("" = home),
 * pictures are "asset:<name>" out of the template's own copies. It is checked and cleaned with the same rules every
 * time it is stored and again every time it is used.
 */
final class UserTemplateService
{
    public const MAX = 30;

    public const MAX_PAGES = 40;

    public const MAX_PICTURES = 150;

    private const MAX_BYTES = 3 * 1024 * 1024;

    public function __construct(
        private readonly TemplateRegistry $registry,
        private readonly SitePresets $presets,
        private readonly PortablePreset $portable,
        private readonly TemplateAssets $assets,
        private readonly SectionWalker $walker,
        private readonly SiteRenderContextFactory $contexts,
        private readonly MediaImageProcessor $images,
    ) {}

    /** @return Collection<int, UserTemplate> without their pages */
    public function list(User $owner): Collection
    {
        return UserTemplate::query()->where('owner_id', $owner->getKey())->orderByDesc('updated_at')->orderBy('id')
            ->get(['id', 'owner_id', 'kind', 'name', 'description', 'look', 'created_at', 'updated_at']);
    }

    /** One of this person's templates; anyone else's does not exist (ModelNotFoundException). */
    public function find(User $owner, string $id): UserTemplate
    {
        return UserTemplate::query()->where('owner_id', $owner->getKey())->whereKey(Str::isUuid($id) ? $id : null)->firstOrFail();
    }

    /** A template in the gallery with its content, to look at before copying. @return array{0: array, 1: array} */
    public function gallery(string $key): array
    {
        $look = $this->look($key);
        try {
            return [$look, $this->presets->document($look['key'])];
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['source' => 'This template has no content to copy yet.']);
        }
    }

    /** A copy of a template in the gallery. */
    public function copyGallery(User $owner, string $key, string $name, string $description = ''): UserTemplate
    {
        [$look, $document] = $this->gallery($key);

        return $this->create($owner, $look['category'], $look['key'], $name, $description,
            SitePresets::assets($document['assets'] ?? null), static fn (array $assets): array => ['assets' => $assets] + $document);
    }

    /** A copy of one of this person's own templates. */
    public function copyOwn(User $owner, string $id, string $name, string $description = ''): UserTemplate
    {
        $source = $this->find($owner, $id);

        return $this->create($owner, $source->kind, $source->look, $name, $description,
            SitePresets::assets($source->preset['assets'] ?? null), static fn (array $assets): array => ['assets' => $assets] + $source->preset);
    }

    /** What the editor shows of one of this person's sites now, published or not. */
    public function copySite(User $owner, Tenant $site, string $name, string $description = ''): UserTemplate
    {
        SiteAccess::authorizeManage($owner, $site);
        $kind = (string) $site->site_type;
        $source = $this->portable->read($site, drafts: true);
        $source['theme'] ??= TenantScope::run($site, fn (): array => $this->contexts->draftTheme($site));
        $look = $this->registry->get((string) ($source['theme']['template_key'] ?? ''), $kind);
        if ($look === null || self::isHotel($look['key'])) {
            throw ValidationException::withMessages(['source' => 'This site cannot be saved as a template.']);
        }

        return $this->create($owner, $kind, $look['key'], $name, $description, $source['media'],
            fn (array $assets): array => $this->portable->document($source, $assets, $kind));
    }

    /** One home page to start from, in the look of a gallery template. */
    public function start(User $owner, string $lookKey, string $name, string $description = ''): UserTemplate
    {
        $look = $this->look($lookKey);
        $built = $this->presets->minimal($look['key'], $look['category']);

        return $this->create($owner, $look['category'], $look['key'], $name, $description, [],
            fn (): array => $this->portable->document(['samples' => ['products' => [], 'projects' => []]] + $built, [], $look['category']));
    }

    /** @param array{name?: string, description?: string, look?: string} $details */
    public function describe(User $owner, string $id, array $details): UserTemplate
    {
        $template = $this->find($owner, $id);
        if (isset($details['look'])) {
            $details['look'] = $this->look($details['look'], $template->kind)['key'];
        }
        $template->fill(array_intersect_key($details, ['name' => 1, 'description' => 1, 'look' => 1]))->save();

        return $template;
    }

    /**
     * Adds a page ($page null) or changes one, named by its address ("" = home). $sections gets the page's sections
     * and returns the new ones. A new address is followed by every link to the page.
     *
     * @param  array{title?: string, slug?: string, seo_title?: string, seo_description?: string}  $fields
     * @param  (callable(list<array>): list<array>)|null  $sections
     * @return array{0: UserTemplate, 1: array} the template and the page as stored
     */
    public function savePage(User $owner, string $id, ?string $page, array $fields, ?callable $sections = null): array
    {
        $slug = $page;
        $template = $this->change($owner, $id, function (array $document) use ($page, $fields, $sections, &$slug): array {
            $slugs = array_column($document['pages'], 'slug');
            $at = $page === null ? count($document['pages']) : array_search($page, $slugs, true);
            if ($at === false) {
                throw ValidationException::withMessages(['page' => 'This template has no page with this address.']);
            }
            if ($page === null && count($slugs) >= self::MAX_PAGES) {
                throw ValidationException::withMessages(['page' => 'A template can have up to '.self::MAX_PAGES.' pages.']);
            }
            // The home page always is at "/".
            $slug = $page === '' ? '' : ($fields['slug'] ?? $page ?? $this->freeSlug((string) ($fields['title'] ?? ''), $slugs));
            if ($slug !== $page) {
                if (! PageSlugs::isValid($slug) || PageSlugs::isReserved($slug)) {
                    throw ValidationException::withMessages(['slug' => 'This address cannot be used. Use lowercase letters, numbers and hyphens, and not a word the site needs itself.']);
                }
                if (in_array($slug, $slugs, true)) {
                    throw ValidationException::withMessages(['slug' => 'Another page of this template already uses this address.']);
                }
            }
            $stored = $document['pages'][$at] ?? ['title' => 'Page', 'kind' => 'page', 'seo_title' => '', 'seo_description' => '', 'sections' => []];
            $document['pages'][$at] = ['slug' => $slug] + array_intersect_key($fields, ['title' => 1, 'seo_title' => 1, 'seo_description' => 1]) + $stored;
            if ($page !== null && $slug !== $page) {
                $document = $this->relink($document, $page, $slug);
            }
            if ($sections !== null) {
                $document['pages'][$at]['sections'] = $sections($document['pages'][$at]['sections']);
            }

            return $document;
        });

        return [$template, collect($template->preset['pages'])->firstWhere('slug', $slug)];
    }

    /** Links to the page stop pointing anywhere. */
    public function removePage(User $owner, string $id, string $page): UserTemplate
    {
        return $this->change($owner, $id, function (array $document) use ($page): array {
            if ($page === '') {
                throw ValidationException::withMessages(['page' => 'The home page cannot be deleted.']);
            }
            $left = array_values(array_filter($document['pages'], static fn (array $p): bool => $p['slug'] !== $page));
            if (count($left) === count($document['pages'])) {
                throw ValidationException::withMessages(['page' => 'This template has no page with this address.']);
            }

            return $this->relink(['pages' => $left] + $document, $page, null);
        });
    }

    /** @param callable(array): array $change gets the theme (header, footer, menus, style, …) and returns the new one */
    public function saveDesign(User $owner, string $id, callable $change): UserTemplate
    {
        return $this->change($owner, $id, static fn (array $document): array => ['theme' => $change($document['theme'])] + $document);
    }

    /**
     * Changes the document. $change gets the stored one and returns the new one; the row stays locked meanwhile, so
     * two changes at the same time cannot undo each other.
     *
     * @param  callable(array): array  $change
     */
    private function change(User $owner, string $id, callable $change): UserTemplate
    {
        return (new UserTemplate)->getConnection()->transaction(function () use ($owner, $id, $change): UserTemplate {
            $template = UserTemplate::query()->where('owner_id', $owner->getKey())->whereKey(Str::isUuid($id) ? $id : null)->lockForUpdate()->firstOrFail();
            // Pictures are only ever added by addPicture(): a document can never point at somebody else's file.
            $document = ['assets' => $template->preset['assets'] ?? []] + $change($template->preset);
            $this->assertReferences($document);
            $template->preset = $this->checked($template->look, $template->kind, $document);
            $template->updated_at = now();
            $template->save();

            return $template;
        });
    }

    /** @return array{name: string, url: string, alt: string, width: int, height: int} */
    public function addPicture(User $owner, string $id, string $raw, string $fileName, string $alt): array
    {
        $template = $this->find($owner, $id);
        $name = 'u'.Str::lower(Str::random(11));
        $stored = $this->images->storeResponsive($raw, TemplateAssets::directory($template->folder(), 1), $name);
        if ($stored === null) {
            throw ValidationException::withMessages(['picture' => 'We could not read this picture. Use a JPG, PNG or WebP file.']);
        }
        $asset = $stored + ['alt' => mb_substr($alt, 0, 200), 'name' => mb_substr($fileName, 0, 255)];
        try {
            $template->getConnection()->transaction(function () use ($owner, $id, $name, $asset): void {
                $template = UserTemplate::query()->where('owner_id', $owner->getKey())->lockForUpdate()->findOrFail($id);
                $preset = $template->preset;
                if (count($preset['assets'] ?? []) >= self::MAX_PICTURES) {
                    throw ValidationException::withMessages(['picture' => 'A template can hold up to '.self::MAX_PICTURES.' pictures.']);
                }
                $preset['assets'][$name] = $asset;
                $template->update(['preset' => $preset]);
            });
        } catch (Throwable $failure) {
            $this->assets->deleteFiles(array_values($stored['widths']));
            throw $failure;
        }

        return ['name' => 'asset:'.$name, 'url' => $this->assets->resolve([$name => $asset])[$name]['url'], 'alt' => $asset['alt'], 'width' => $asset['width'], 'height' => $asset['height']];
    }

    /** Sites made with it have their own copies of everything and stay as they are. */
    public function delete(User $owner, string $id): void
    {
        $template = $this->find($owner, $id);
        $template->delete();
        Storage::disk('public')->deleteDirectory('templates/'.$template->folder());
    }

    /**
     * Ready to show or to put on a site (SitePresets::fromDocument).
     *
     * @param  array{brand?: string, email?: ?string}  $options
     *
     * @throws ValidationException|InvalidArgumentException when the section library changed so much that it no longer fits
     */
    public function build(UserTemplate $template, array $options = []): array
    {
        return $this->presets->fromDocument($this->manifest($template)['key'], $template->kind, $template->preset, $options);
    }

    /** The gallery template it is drawn with, or the first of its kind when that one is gone. */
    public function manifest(UserTemplate $template): array
    {
        return $this->registry->get($template->look, $template->kind)
            ?? $this->registry->get((string) array_key_first($this->registry->allFor($template->kind)), $template->kind)
            ?? throw new InvalidArgumentException('No template for this kind of site.');
    }

    /** Its pictures: value to use in a section => what it shows. @return array<string, array{url: string, alt: string}> */
    public function pictures(UserTemplate $template): array
    {
        $out = [];
        foreach ($this->assets->resolve(SitePresets::assets($template->preset['assets'] ?? null)) as $name => $picture) {
            $out['asset:'.$name] = ['url' => $picture['url'], 'alt' => $picture['alt']];
        }

        return $out;
    }

    /** Hotel sites draw fixed pages of their own, so there is nothing of them to copy or change. */
    public static function isHotel(string $key): bool
    {
        return in_array($key, HotelBookingService::TEMPLATE_KEYS, true);
    }

    /** A template that is in the gallery now. Drafts and hidden ones of the platform cannot be found this way. */
    private function look(string $key, ?string $kind = null): array
    {
        $found = $this->registry->find($key);
        if ($found === null || $found['status'] !== 'published' || ($kind !== null && $found['category'] !== $kind)) {
            throw ValidationException::withMessages(['source' => 'There is no such template in the gallery'.($kind !== null ? ' for this kind of site' : '').'.']);
        }
        if (self::isHotel($key)) {
            throw ValidationException::withMessages(['source' => 'This template is a complete hotel site and cannot be copied. Use it for a new site instead.']);
        }

        return $found;
    }

    /**
     * @param  array<int|string, array>  $pictures  files to copy, by media id or name
     * @param  callable(array): array  $document  builds the document from the copied pictures
     */
    private function create(User $owner, string $kind, string $look, string $name, string $description, array $pictures, callable $document): UserTemplate
    {
        $this->assertRoom($owner);
        $template = new UserTemplate(['owner_id' => $owner->getKey(), 'kind' => $kind, 'name' => $name, 'description' => $description, 'look' => $look]);
        $template->id = (string) Str::uuid();
        $copied = $this->assets->snapshot(array_slice($pictures, 0, self::MAX_PICTURES, true), $template->folder(), 1);
        try {
            $template->preset = $this->checked($look, $kind, $document($copied['assets']));
            $template->getConnection()->transaction(function () use ($owner, $template): void {
                // The row lock makes the limit hold when several are made at once.
                User::on($template->getConnectionName())->whereKey($owner->getKey())->lockForUpdate()->first();
                $this->assertRoom($owner);
                $template->save();
            });
        } catch (Throwable $failure) {
            $this->assets->deleteFiles($copied['files']);
            throw $failure;
        }

        return $template;
    }

    private function assertRoom(User $owner): void
    {
        if (UserTemplate::query()->where('owner_id', $owner->getKey())->count() >= self::MAX) {
            throw ValidationException::withMessages(['name' => 'You can have up to '.self::MAX.' templates. Delete one you no longer need.']);
        }
    }

    /**
     * The document as it is stored: built with the rules every template has to follow (unknown settings dropped, texts
     * cleaned, links checked) and turned back into a portable one.
     */
    private function checked(string $look, string $kind, array $document): array
    {
        try {
            $built = $this->presets->fromDocument($look, $kind, $document);
        } catch (InvalidArgumentException $failure) {
            throw ValidationException::withMessages(['pages' => $failure->getMessage()]);
        }
        $samples = $built['samples'] ?? ['products' => [], 'projects' => []];
        $out = $this->portable->document(['samples' => $samples] + $built, $built['assets'], $kind);
        if (array_filter($out['samples']) === []) {
            unset($out['samples']); // the look's own samples are shown
        }
        if (strlen((string) json_encode($out)) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['pages' => 'This template is too large. Use fewer pages or shorter texts.']);
        }

        return $out;
    }

    /** An address from the title that no page has yet. @param list<string> $taken */
    private function freeSlug(string $title, array $taken): string
    {
        $slug = $base = PageSlugs::fromTitle($title);
        for ($n = 2; in_array($slug, $taken, true) || PageSlugs::isReserved($slug); $n++) {
            $slug = PageSlugs::withSuffix($base, $n);
        }

        return $slug;
    }

    /** Points every link to the page $from at $to, or nowhere. */
    private function relink(array $document, string $from, ?string $to): array
    {
        $link = static fn (mixed $link): mixed => is_array($link) && ($link['kind'] ?? null) === 'page' && ($link['page'] ?? null) === $from
            ? ($to === null ? ['kind' => 'none', 'page' => null, 'url' => null] : ['page' => $to] + $link) : $link;
        $map = static fn (Field $field, mixed $value): mixed => $field->type === 'link' ? $link($value) : $value;
        foreach ($document['pages'] as $i => $page) {
            $document['pages'][$i]['sections'] = $this->walker->mapValues($page['sections'], $map);
        }
        foreach ($document['theme']['sections'] ?? [] as $key => $section) {
            $document['theme']['sections'][$key] = $this->walker->mapValues([['type' => $key] + $section], $map)[0];
        }
        $menu = static function (array $items) use (&$menu, $link): array {
            return array_map(static fn (array $item): array => ['link' => $link($item['link'] ?? null), 'children' => $menu($item['children'] ?? [])] + $item, $items);
        };
        $document['theme']['menus'] = array_map($menu, $document['theme']['menus'] ?? []);

        return $document;
    }

    /** Building drops wrong pictures and page links without a word; here they are named, so they can be corrected. */
    private function assertReferences(array $document): void
    {
        $slugs = array_column($document['pages'], 'slug');
        $assets = SitePresets::assets($document['assets'] ?? null);
        $check = function (array $sections, string $where) use ($slugs, $assets): void {
            $this->walker->mapValues($sections, static function (Field $field, mixed $value) use ($slugs, $assets, $where): mixed {
                if ($field->type === 'link' && is_array($value) && ($value['kind'] ?? null) === 'page' && is_string($value['page'] ?? null)
                    && ! in_array($value['page'], [...$slugs, 'home'], true)) {
                    throw ValidationException::withMessages([$where => $field->label.' links to the page "'.mb_substr($value['page'], 0, 80).'", which this template does not have.']);
                }
                if ($field->type === 'image' && $value !== null && $value !== '' && ! (is_string($value)
                    && (str_starts_with($value, 'asset:') ? isset($assets[substr($value, 6)]) : SectionValidator::imageValue($value) !== null && str_starts_with($value, 'demo:')))) {
                    throw ValidationException::withMessages([$where => $field->label.' is not a picture of this template. Use "asset:<name>" as listed under pictures.']);
                }

                return $value;
            });
        };
        foreach ($document['pages'] as $page) {
            $check($page['sections'], 'page '.($page['slug'] === '' ? 'home' : $page['slug']));
        }
        foreach (is_array($document['theme']['sections'] ?? null) ? $document['theme']['sections'] : [] as $key => $section) {
            if (is_array($section)) {
                $check([['type' => $key] + $section], (string) $key);
            }
        }
    }
}

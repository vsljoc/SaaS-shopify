<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteTemplate;
use App\Models\User;
use App\Repositories\SiteTemplateRepository;
use App\Repositories\TemplateCategoryRepository;
use App\Site\NoAppViews;
use App\Site\SitePresets;
use App\Site\TemplateRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Template packs (design/notes/TEMPLATES.md §6): a released template as files that can live in git
 * and be loaded on another install. A pack is a folder <key>/ holding template.json (the template's
 * name, kind, style, palette and its released preset), assets/ (the preset's pictures, every
 * width) and, when the template has one, thumbnail.<webp|png|jpg> (its gallery card picture). Export reads the current release; import stores the pack as the template's next release
 * (a new row the first time), copying the pictures to templates/<key>/v<n>/ like a release does and
 * validating the preset the same way. Built-in templates are neither exported nor replaced.
 */
class TemplatePackService
{
    public const FORMAT = 1;

    private const KEY = '/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/';

    private const FILE = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}$/';

    /** Picture types a pack's thumbnail may have. */
    private const THUMBNAIL_TYPES = ['webp', 'png', 'jpg'];

    /** Largest thumbnail a pack may carry, in bytes. */
    private const THUMBNAIL_MAX = 2_000_000;

    /** Gallery category (slug) a new template gets when its pack names none that exists here; the console can change it. */
    private const CATEGORIES = ['ecommerce' => 'online-stores', 'dynamic_website' => 'websites'];

    public function __construct(
        private readonly SiteTemplateRepository $templates,
        private readonly SitePresets $presets,
        private readonly TemplateRegistry $registry,
        private readonly TemplateCategoryRepository $categories,
    ) {}

    public static function defaultDirectory(): string
    {
        return resource_path('template-packs');
    }

    /** @return list<string> the packs in a folder, by name */
    public function keys(string $directory): array
    {
        return array_map(static fn (string $file): string => basename(dirname($file)), File::glob(rtrim($directory, '/').'/*/template.json'));
    }

    /**
     * The keys no template here has yet, whatever the template's status.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function missing(array $keys): array
    {
        return array_values(array_diff($keys, $this->templates->existingKeys($keys)));
    }

    /**
     * Writes the template's current release to <directory>/<key>/.
     *
     * @return array{path: string, version: int, pictures: int, files: int}
     */
    public function export(string $key, string $directory): array
    {
        $template = SiteTemplate::query()->where('key', $key)->first();
        if ($template === null) {
            throw new InvalidArgumentException("There is no template \"$key\".");
        }
        if ($template->builtin) {
            throw new InvalidArgumentException("\"$key\" is built in; it already ships with the code.");
        }
        $preset = is_array($template->preset) ? $template->preset : [];
        if ($template->version < 1 || ($preset['pages'] ?? []) === []) {
            throw new InvalidArgumentException("\"$key\" has not been released yet.");
        }

        $folder = rtrim($directory, '/').'/'.$key;
        File::deleteDirectory($folder.'/assets');
        File::ensureDirectoryExists($folder.'/assets');
        $disk = Storage::disk('public');
        $prefix = 'templates/'.$key.'/v'.$template->version.'/';
        $files = 0;
        $rewrite = static function (mixed $path) use ($disk, $prefix, $folder, &$files): ?string {
            if (! is_string($path) || ! str_starts_with($path, $prefix) || str_contains($path, '..')) {
                return null;
            }
            $name = basename($path);
            if (! preg_match(self::FILE, $name) || ! $disk->exists($path)) {
                return null;
            }
            if (! is_file($folder.'/assets/'.$name)) {
                File::copy($disk->path($path), $folder.'/assets/'.$name);
                $files++;
            }

            return 'assets/'.$name;
        };

        $assets = [];
        foreach (is_array($preset['assets'] ?? null) ? $preset['assets'] : [] as $name => $asset) {
            $main = $rewrite($asset['path'] ?? null);
            if ($main === null) {
                continue; // a picture whose file is gone is left out, as a release would
            }
            $widths = [];
            foreach (is_array($asset['widths'] ?? null) ? $asset['widths'] : [] as $width => $path) {
                $copied = $rewrite($path);
                if ($copied !== null) {
                    $widths[(string) $width] = $copied;
                }
            }
            $assets[$name] = ['path' => $main, 'widths' => $widths] + $asset;
        }
        $preset['assets'] = $assets;

        $pack = [
            'format' => self::FORMAT,
            'key' => $template->key,
            'kind' => $template->kind,
            'category' => $template->templateCategory?->slug,
            'name' => $template->name,
            'description' => (string) $template->description,
            'style' => $template->style,
            'palette' => $template->palette,
            'based_on' => $template->based_on,
            'sort_order' => (int) $template->sort_order,
            'version' => (int) $template->version,
            'preset' => $preset,
        ];
        File::put($folder.'/template.json', json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");

        // The gallery card picture travels with the pack; without one the card shows the style's.
        foreach (File::glob($folder.'/thumbnail.*') as $stale) {
            File::delete($stale);
        }
        $thumb = $template->thumbnail_path;
        if (is_string($thumb) && $thumb !== '' && $disk->exists($thumb)) {
            $ext = strtolower(pathinfo($thumb, PATHINFO_EXTENSION));
            if (in_array($ext, self::THUMBNAIL_TYPES, true)) {
                File::copy($disk->path($thumb), $folder.'/thumbnail.'.$ext);
                $files++;
            }
        }

        return ['path' => $folder, 'version' => (int) $template->version, 'pictures' => count($assets), 'files' => $files];
    }

    /**
     * Stores the pack in <folder> as the template's next release. A template that already exists is
     * only replaced with $replace (its name, style and palette follow the pack too).
     *
     * @return array{key: string, version: int, created: bool}
     */
    public function import(string $folder, ?User $actor = null, bool $replace = false): array
    {
        $pack = $this->read($folder);
        $key = $pack['key'];
        // Rule: templates never show an app view (see NoAppViews).
        if (($found = NoAppViews::find(['description' => $pack['description'], 'preset' => array_diff_key($pack['preset'], ['assets' => true])])) !== null) {
            throw new InvalidArgumentException("\"$key\" shows an app view, which templates never do ($found).");
        }
        $written = [];
        try {
            return $this->templates->connection()->transaction(function () use ($pack, $key, $folder, $actor, $replace, &$written): array {
                $template = $this->templates->lockByKey($key);
                $created = $template === null;
                if (! $created && $template->builtin) {
                    throw new InvalidArgumentException("\"$key\" is built in and cannot be replaced by a pack.");
                }
                if (! $created && ! $replace) {
                    throw new InvalidArgumentException("\"$key\" already exists here. Run again with --replace to release the pack as its next version.");
                }
                $details = [
                    'kind' => $pack['kind'], 'name' => $pack['name'], 'description' => $pack['description'],
                    'style' => $pack['style'], 'palette' => $pack['palette'], 'based_on' => $pack['based_on'],
                    'sort_order' => $pack['sort_order'],
                ];
                if ($created) {
                    $template = $this->templates->create(['key' => $key, 'status' => 'published', 'version' => 0, 'builtin' => false, 'created_by' => $actor?->getKey(),
                        'template_category_id' => $this->categories->idBySlug($pack['category']) ?? $this->categories->idBySlug(self::CATEGORIES[$pack['kind']] ?? '')] + $details);
                } else {
                    if ($template->kind !== $pack['kind']) {
                        throw new InvalidArgumentException("\"$key\" here is a {$template->kind} template; the pack is {$pack['kind']}.");
                    }
                    $template->forceFill($details)->save();
                }

                // The preset names its own template (theme.template_key): the registry must know the row
                // that was just written, or a long-running process validates against a stale list.
                $this->registry->refresh();
                $version = $template->version + 1;
                $preset = $pack['preset'];
                $preset['assets'] = $this->copyPictures($preset['assets'] ?? [], $folder, $key, $version, $written);
                try {
                    $this->presets->fromDocument($key, (string) $template->kind, $preset);
                } catch (ValidationException $failure) {
                    $first = collect($failure->errors())->map(static fn (array $m, string $path): string => $path.': '.($m[0] ?? ''))->first();
                    throw new InvalidArgumentException('The pack has a setting a template cannot carry ('.$first.').');
                }

                $thumbnail = $this->copyThumbnail($folder, $key, $version, $written);

                $template->forceFill([
                    'preset' => $preset, 'version' => $version,
                    'thumbnail_path' => $thumbnail ?? $template->thumbnail_path,
                    'released_by' => $actor?->getKey(), 'released_at' => now(),
                ])->save();
                $this->templates->storeVersion($template, $version, $preset, 'Imported from a template pack (exported as v'.$pack['version'].').', $actor?->getKey());
                $this->registry->refresh();

                return ['key' => $key, 'version' => $version, 'created' => $created];
            });
        } catch (Throwable $failure) {
            if ($written !== []) {
                Storage::disk('public')->delete($written);
            }
            throw $failure;
        }
    }

    /**
     * Copies the pack's thumbnail (if any) to templates/<key>/thumbnails/pack-v<version>.<ext> and
     * returns that path. A file that is not a picture of an allowed type, or is too large, is refused.
     *
     * @param  list<string>  $written
     */
    private function copyThumbnail(string $folder, string $key, int $version, array &$written): ?string
    {
        foreach (self::THUMBNAIL_TYPES as $ext) {
            $source = rtrim($folder, '/').'/thumbnail.'.$ext;
            if (! is_file($source)) {
                continue;
            }
            $info = @getimagesize($source);
            $mime = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg'][$ext];
            if (filesize($source) > self::THUMBNAIL_MAX || ! is_array($info) || ($info['mime'] ?? '') !== $mime) {
                throw new InvalidArgumentException('thumbnail.'.$ext.' is not a '.strtoupper($ext).' picture under 2 MB.');
            }
            $target = 'templates/'.$key.'/thumbnails/pack-v'.$version.'.'.$ext;
            Storage::disk('public')->put($target, (string) file_get_contents($source));
            $written[] = $target;

            return $target;
        }

        return null;
    }

    /** The pack's template.json, checked for shape before anything is stored. */
    private function read(string $folder): array
    {
        $file = rtrim($folder, '/').'/template.json';
        if (! is_file($file)) {
            throw new InvalidArgumentException("No template.json in $folder.");
        }
        $pack = json_decode((string) file_get_contents($file), true);
        if (! is_array($pack) || ($pack['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException('template.json is not a template pack this version can read.');
        }
        $key = (string) ($pack['key'] ?? '');
        if (! preg_match(self::KEY, $key) || $key !== basename(rtrim($folder, '/'))) {
            throw new InvalidArgumentException('The pack key must be lowercase letters, numbers and dashes, and match its folder name.');
        }
        if (! in_array($pack['kind'] ?? null, SiteTemplate::KINDS, true)) {
            throw new InvalidArgumentException('The pack has an unknown kind of site.');
        }
        if (TemplateRegistry::style((string) ($pack['style'] ?? '')) === null) {
            throw new InvalidArgumentException('The pack uses a template style this install does not have.');
        }
        if (! is_array($pack['preset'] ?? null) || ! is_array($pack['preset']['pages'] ?? null) || $pack['preset']['pages'] === []) {
            throw new InvalidArgumentException('The pack has no pages.');
        }

        return [
            'key' => $key,
            'kind' => $pack['kind'],
            'category' => is_string($pack['category'] ?? null) ? $pack['category'] : '',
            'name' => mb_substr(trim((string) ($pack['name'] ?? $key)), 0, 80) ?: $key,
            'description' => mb_substr(trim((string) ($pack['description'] ?? '')), 0, 300),
            'style' => (string) $pack['style'],
            'palette' => is_array($pack['palette'] ?? null) ? $pack['palette'] : null,
            'based_on' => is_string($pack['based_on'] ?? null) ? $pack['based_on'] : null,
            'sort_order' => (int) ($pack['sort_order'] ?? 100),
            'version' => (int) ($pack['version'] ?? 0),
            'preset' => $pack['preset'],
        ];
    }

    /**
     * Copies the pack's pictures to templates/<key>/v<version>/ and points the preset at them.
     * Pictures whose files are missing from the pack are left out.
     *
     * @param  list<string>  $written  every file stored, so a failure can remove them
     */
    private function copyPictures(mixed $assets, string $folder, string $key, int $version, array &$written): array
    {
        $disk = Storage::disk('public');
        $directory = 'templates/'.$key.'/v'.$version;
        $copy = static function (mixed $path) use ($disk, $folder, $directory, &$written): ?string {
            if (! is_string($path) || ! str_starts_with($path, 'assets/')) {
                return null;
            }
            $name = substr($path, 7);
            $source = rtrim($folder, '/').'/assets/'.$name;
            if (! preg_match(self::FILE, $name) || ! is_file($source)) {
                return null;
            }
            $target = $directory.'/'.$name;
            if (! in_array($target, $written, true)) {
                $disk->put($target, (string) file_get_contents($source));
                $written[] = $target;
            }

            return $target;
        };

        $out = [];
        foreach (is_array($assets) ? $assets : [] as $name => $asset) {
            if (! is_array($asset) || ! is_string($name) || ! preg_match('/^[a-z0-9]{1,40}$/', $name)) {
                continue;
            }
            $main = $copy($asset['path'] ?? null);
            if ($main === null) {
                continue;
            }
            $widths = [];
            foreach (is_array($asset['widths'] ?? null) ? $asset['widths'] : [] as $width => $path) {
                $stored = $copy($path);
                if ($stored !== null) {
                    $widths[(string) $width] = $stored;
                }
            }
            $out[$name] = ['path' => $main, 'widths' => $widths] + $asset;
        }

        return $out;
    }
}

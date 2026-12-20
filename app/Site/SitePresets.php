<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\SiteTemplate;
use App\Site\Sections\Field;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionValidator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Starter content for a template (design/notes/TEMPLATES.md §2): the template's released preset
 * (site_templates.preset), for a built-in without a release resources/templates/{key}.json, for a
 * new template not released yet the preset of the template it was based on.
 *
 *   {"theme": Theme without template_key, "pages": [{"title", "slug", "kind", "sections": [...]}],
 *    "assets": {name: {path, widths, width, height, alt, …}}, "samples": {products, projects}}
 *
 * Image values are "demo:<name>" (built-in sample art) or "asset:<name>" (a picture in assets,
 * copied into the new site's media library by PresetInstaller).
 *
 * In a preset, a page link names the target page by slug: {"kind": "page", "page": "about"}
 * ("" is the home page); an integer is the 1-based position in "pages". build() validates the
 * whole preset in memory with temporary page ids 1..n (the position in the returned list), so
 * the result can be rendered as a demo straight away or written to a site by PresetInstaller.
 * When the file is missing or invalid, buildOrFallback() uses a minimal preset made in code.
 */
final class SitePresets
{
    public function __construct(
        private readonly Registry $registry,
        private readonly SectionValidator $sections,
        private readonly ThemeValidator $themes,
        private readonly TemplateRegistry $templates,
        private readonly SectionWalker $walker,
    ) {}

    public static function path(string $templateKey): string
    {
        return resource_path('templates/'.$templateKey.'.json');
    }

    /**
     * The template's preset, or the minimal one when its file is missing or invalid. Options:
     * brand (the site's name in the header, footer and search title) and email (replaces the
     * preset's sample addresses @….example).
     *
     * @param  array{brand?: string, email?: ?string}  $options
     * @return array{theme: array, pages: list<array{id: int, title: string, slug: string, kind: string, seo_title: string, seo_description: string, sections: list<array>}>}
     */
    public function buildOrFallback(string $templateKey, string $kind, array $options = []): array
    {
        try {
            return $this->build($templateKey, $kind, $options);
        } catch (Throwable $failure) {
            if (is_file(self::path($templateKey))) {
                Log::warning('Template preset is invalid; using the minimal preset', [
                    'template' => $templateKey, 'exception_type' => $failure::class,
                    'errors' => $failure instanceof ValidationException ? array_slice($failure->errors(), 0, 5, true) : null,
                ]);
            }

            return $this->minimal($templateKey, $kind, $options);
        }
    }

    /**
     * @throws ValidationException|InvalidArgumentException|JsonException
     */
    public function build(string $templateKey, string $kind, array $options = []): array
    {
        $template = $this->templates->get($templateKey, $kind) ?? throw new InvalidArgumentException('Unknown template for this kind of site.');

        return $this->fromDocument($template['key'], $kind, $this->document($template['key']), $options);
    }

    /**
     * Builds a preset document that is not stored yet (a release being prepared).
     *
     * @throws ValidationException|InvalidArgumentException
     */
    public function fromDocument(string $templateKey, string $kind, array $preset, array $options = []): array
    {
        if (! is_array($preset['pages'] ?? null) || $preset['pages'] === []) {
            throw new InvalidArgumentException('The preset has no pages.');
        }
        $assets = self::assets($preset['assets'] ?? null);
        $built = SectionValidator::allowingAssets(array_keys($assets), fn (): array => $this->normalise(
            $templateKey, $kind, is_array($preset['theme'] ?? null) ? $preset['theme'] : [], $preset['pages'], $options, $assets,
        ));
        $built['assets'] = $assets;
        $built['samples'] = self::samples($preset['samples'] ?? null, $assets);

        return $built;
    }

    /**
     * The stored preset document of a template: its release, else (built-ins) its JSON file, else
     * the document of the template it was based on.
     *
     * @throws InvalidArgumentException|JsonException
     */
    public function document(string $templateKey, int $depth = 0): array
    {
        if ($depth > 5) {
            throw new InvalidArgumentException('Templates are based on each other in a loop.');
        }
        $template = $this->templates->find($templateKey) ?? throw new InvalidArgumentException('Unknown template.');
        $stored = $template['id'] > 0 ? SiteTemplate::query()->whereKey($template['id'])->value('preset') : null;
        if (is_array($stored) && $stored !== []) {
            return $stored;
        }
        if ($template['builtin']) {
            $file = self::path($template['key']);
            if (! is_file($file)) {
                throw new InvalidArgumentException('No preset file for '.$template['key'].'.');
            }
            $preset = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);

            return is_array($preset) ? $preset : throw new InvalidArgumentException('The preset file is not an object.');
        }
        if (is_string($template['based_on']) && $template['based_on'] !== '' && $template['based_on'] !== $template['key']) {
            return $this->document($template['based_on'], $depth + 1);
        }

        throw new InvalidArgumentException('The template has no preset yet.');
    }

    /**
     * Valid template pictures: name => file data. Files must sit under templates/ on the public disk.
     *
     * @return array<string, array{path: string, widths: array<int, string>, width: int, height: int, alt: string, name: string, mime: string, bytes: int}>
     */
    public static function assets(mixed $assets): array
    {
        $out = [];
        $safe = static fn (mixed $path): bool => is_string($path) && preg_match('#^templates/[a-z0-9][a-z0-9/_.-]{0,200}$#', $path) === 1 && ! str_contains($path, '..');
        foreach (is_array($assets) ? $assets : [] as $name => $asset) {
            if (! is_string($name) || ! preg_match('/^[a-z0-9]{1,24}$/', $name) || ! is_array($asset) || ! $safe($asset['path'] ?? null)) {
                continue;
            }
            $widths = [];
            foreach (is_array($asset['widths'] ?? null) ? $asset['widths'] : [] as $w => $path) {
                if (is_numeric($w) && (int) $w > 0 && $safe($path)) {
                    $widths[(int) $w] = $path;
                }
            }
            $out[$name] = [
                'path' => $asset['path'],
                'widths' => $widths,
                'width' => max(1, (int) ($asset['width'] ?? 1)),
                'height' => max(1, (int) ($asset['height'] ?? 1)),
                'alt' => mb_substr(is_string($asset['alt'] ?? null) ? $asset['alt'] : '', 0, 200),
                'name' => mb_substr(is_string($asset['name'] ?? null) ? $asset['name'] : $name, 0, 255),
                'mime' => is_string($asset['mime'] ?? null) && preg_match('#^image/[a-z0-9.+-]{1,30}$#', $asset['mime']) ? $asset['mime'] : 'image/webp',
                'bytes' => max(0, (int) ($asset['bytes'] ?? 0)),
            ];
            if (count($out) >= 200) {
                break;
            }
        }

        return $out;
    }

    /** Preview samples: up to 8 products and 6 projects, pictures only from the template's assets. */
    private static function samples(mixed $samples, array $assets): ?array
    {
        if (! is_array($samples)) {
            return null;
        }
        $image = static fn (mixed $value): ?string => is_string($value) && ((str_starts_with($value, 'asset:') && isset($assets[substr($value, 6)])) || preg_match('/^demo:[a-z0-9-]{1,60}$/', $value)) ? $value : null;
        $text = static fn (mixed $value, int $max): string => mb_substr(is_string($value) ? trim($value) : '', 0, $max);
        $products = [];
        foreach (array_slice(is_array($samples['products'] ?? null) ? array_values($samples['products']) : [], 0, 8) as $p) {
            if (is_array($p) && $text($p['name'] ?? '', 120) !== '') {
                $price = max(0, (int) ($p['price_minor'] ?? 0));
                $compare = isset($p['compare_at_minor']) ? (int) $p['compare_at_minor'] : null;
                $products[] = [
                    'name' => $text($p['name'], 120), 'description' => $text($p['description'] ?? '', 300),
                    'price_minor' => $price, 'compare_at_minor' => $compare !== null && $compare > $price ? $compare : null,
                    'stock_quantity' => max(0, (int) ($p['stock_quantity'] ?? 0)), 'image' => $image($p['image'] ?? null),
                ];
            }
        }
        $projects = [];
        foreach (array_slice(is_array($samples['projects'] ?? null) ? array_values($samples['projects']) : [], 0, 6) as $p) {
            if (is_array($p) && $text($p['title'] ?? '', 120) !== '') {
                $projects[] = ['title' => $text($p['title'], 120), 'summary' => $text($p['summary'] ?? '', 300), 'body' => $text($p['body'] ?? '', 4000), 'image' => $image($p['image'] ?? null)];
            }
        }

        return ['products' => $products, 'projects' => $projects];
    }

    /** A home page with a hero and a text section, and a plain header and footer. */
    public function minimal(string $templateKey, string $kind, array $options = []): array
    {
        $template = $this->templates->get($templateKey, $kind) ?? $this->templates->get((string) array_key_first($this->templates->allFor($kind)), $kind);
        $hero = $this->registry->make('hero');
        $hero['settings']['button_label'] = '';
        $text = $this->registry->make('rich-text');
        $text['settings']['anchor'] = 'about';
        $theme = [
            'accent_token' => 'template',
            'sections' => [
                'announcement' => $this->registry->make('announcement', 'announcement'),
                'header' => $this->registry->make('header', 'header'),
                'footer' => $this->registry->make('footer', 'footer'),
            ],
            'menus' => [
                'header' => [['label' => 'Home', 'link' => ['kind' => 'page', 'page' => '']], ['label' => 'About', 'link' => ['kind' => 'url', 'url' => '#about']]],
                'footer' => [['label' => 'Home', 'link' => ['kind' => 'page', 'page' => '']]],
            ],
            'seo' => ['title' => '', 'description' => ''],
        ];
        $pages = [['title' => 'Home', 'slug' => '', 'kind' => 'home', 'sections' => [$hero, $text]]];

        return $this->normalise($template['key'], $kind, $theme, $pages, $options);
    }

    private function normalise(string $templateKey, string $kind, array $theme, array $pages, array $options, array $assets = []): array
    {
        $brand = trim((string) ($options['brand'] ?? ''));
        $email = is_string($options['email'] ?? null) ? trim($options['email']) : '';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 254) {
            // Sample addresses (anything @….example) become the site's own address everywhere.
            $theme = self::replaceSampleEmails($theme, $email);
            $pages = self::replaceSampleEmails($pages, $email);
        }

        // Pages: one home (slug ''), valid and unique slugs, temporary ids by position.
        $list = [];
        $slugs = [];
        $hasHome = false;
        foreach (array_values($pages) as $i => $page) {
            if (! is_array($page)) {
                continue;
            }
            $isHome = ! $hasHome && (($page['kind'] ?? null) === 'home' || ($page['slug'] ?? null) === '');
            $title = trim(mb_substr((string) ($page['title'] ?? ''), 0, 120)) ?: ($isHome ? 'Home' : 'Page');
            if ($isHome) {
                $slug = '';
                $hasHome = true;
            } else {
                $slug = is_string($page['slug'] ?? null) && PageSlugs::isValid($page['slug']) ? $page['slug'] : PageSlugs::fromTitle($title);
                if (PageSlugs::isReserved($slug)) {
                    $slug = PageSlugs::withSuffix($slug, 2);
                }
                for ($n = 2, $base = $slug; isset($slugs[$slug]); $n++) {
                    $slug = PageSlugs::withSuffix($base, $n);
                }
            }
            $slugs[$slug] = true;
            $list[] = [
                'position' => $i + 1,
                'source' => $page,
                'title' => $title,
                'slug' => $slug,
                'original_slug' => is_string($page['slug'] ?? null) ? $page['slug'] : $slug,
                'kind' => $isHome ? 'home' : 'page',
                'seo_title' => trim(mb_substr((string) ($page['seo_title'] ?? ''), 0, 70)),
                'seo_description' => trim(mb_substr((string) ($page['seo_description'] ?? ''), 0, 160)),
            ];
        }
        if (! $hasHome) {
            throw new InvalidArgumentException('The preset has no home page.');
        }
        // The home page comes first.
        usort($list, static fn (array $a, array $b): int => ($a['kind'] === 'home' ? 0 : 1) <=> ($b['kind'] === 'home' ? 0 : 1));

        $ids = [];
        $bySlug = [];
        $byPosition = [];
        foreach ($list as $i => $page) {
            $ids[] = $i + 1;
            $bySlug[$page['original_slug']] ??= $i + 1;
            $bySlug[$page['slug']] = $i + 1;
            $byPosition[$page['position']] = $i + 1;
        }
        $resolve = static function (mixed $link) use ($bySlug, $byPosition): mixed {
            if (! is_array($link) || ($link['kind'] ?? null) !== 'page') {
                return $link;
            }
            $ref = $link['page'] ?? null;
            $id = is_string($ref) ? ($bySlug[$ref] ?? ($ref === 'home' ? ($bySlug[''] ?? null) : null)) : (is_int($ref) ? ($byPosition[$ref] ?? null) : null);

            return $id === null ? ['kind' => 'none', 'page' => null, 'url' => null] : ['kind' => 'page', 'page' => $id, 'url' => null];
        };
        $prepare = fn (array $sections): array => $this->walker->mapValues($sections, static function (Field $field, mixed $value) use ($resolve, $assets): mixed {
            if ($field->type === 'link') {
                return $resolve($value);
            }

            // Presets carry sample art ("demo:name") and their own pictures ("asset:name") only; a
            // media id would point at another site's picture.
            if (is_string($value) && str_starts_with($value, 'asset:')) {
                return isset($assets[substr($value, 6)]) ? $value : null;
            }

            return is_string($value) && str_starts_with($value, 'demo:') ? $value : null;
        });

        $out = [];
        $errors = [];
        foreach ($list as $i => $page) {
            $sections = is_array($page['source']['sections'] ?? null) ? array_values($page['source']['sections']) : [];
            try {
                $sections = $this->sections->page($prepare($sections), $kind, $ids);
            } catch (ValidationException $failure) {
                foreach ($failure->errors() as $path => $messages) {
                    $errors["pages.$i.$path"] = $messages;
                }
                $sections = [];
            }
            $out[] = [
                'id' => $i + 1,
                'title' => $page['title'],
                'slug' => $page['slug'],
                'kind' => $page['kind'],
                'seo_title' => $page['seo_title'],
                'seo_description' => $page['seo_description'],
                'sections' => $sections,
            ];
        }

        // Theme: the site's name in the header, footer and search title.
        $theme['template_key'] = $templateKey;
        $globals = is_array($theme['sections'] ?? null) ? $theme['sections'] : [];
        foreach (ThemeValidator::GLOBALS as $key) {
            $section = is_array($globals[$key] ?? null) ? $globals[$key] : $this->registry->make($key, $key);
            $section = $prepare([['type' => $key] + $section])[0];
            if ($brand !== '' && $key === 'header') {
                $section['settings']['brand'] = mb_substr($brand, 0, 80);
            }
            if ($brand !== '' && $key === 'footer' && array_key_exists('heading', $section['settings'] ?? [])) {
                $section['settings']['heading'] = mb_substr($brand, 0, 80);
            }
            $globals[$key] = $section;
        }
        $theme['sections'] = $globals;
        $theme['menus'] = $this->resolveMenus(is_array($theme['menus'] ?? null) ? $theme['menus'] : [], $resolve);
        if ($brand !== '') {
            $theme['seo'] = ['title' => mb_substr($brand, 0, ThemeValidator::MAX_SEO_TITLE)] + (is_array($theme['seo'] ?? null) ? $theme['seo'] : []);
        }
        try {
            $theme = $this->themes->validate($theme, $kind, $ids);
        } catch (ValidationException $failure) {
            foreach ($failure->errors() as $path => $messages) {
                $errors["theme.$path"] = $messages;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['theme' => $theme, 'pages' => $out];
    }

    private static function replaceSampleEmails(array $value, string $email): array
    {
        array_walk_recursive($value, static function (mixed &$item) use ($email): void {
            if (is_string($item) && str_contains($item, '.example')) {
                $item = (string) preg_replace_callback('/[A-Za-z0-9._%+-]+@(?:[A-Za-z0-9-]+\.)*example\b/', static fn (): string => $email, $item);
            }
        });

        return $value;
    }

    private function resolveMenus(array $menus, callable $resolve): array
    {
        $walk = static function (mixed $items) use (&$walk, $resolve): mixed {
            if (! is_array($items)) {
                return $items;
            }
            foreach ($items as $i => $item) {
                if (is_array($item)) {
                    $item['link'] = $resolve($item['link'] ?? null);
                    $item['children'] = $walk($item['children'] ?? []);
                    $items[$i] = $item;
                }
            }

            return $items;
        };

        return array_map($walk, $menus);
    }
}

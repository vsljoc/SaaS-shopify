<?php

declare(strict_types=1);

namespace App\Site;

use App\Site\Sections\Field;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionValidator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Starter content for a template: resources/templates/{template-key}.json
 *
 *   {"theme": Theme without template_key, "pages": [{"title", "slug", "kind", "sections": [...]}]}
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
        $file = self::path($template['key']);
        if (! is_file($file)) {
            throw new InvalidArgumentException('No preset file for '.$template['key'].'.');
        }
        $preset = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($preset) || ! is_array($preset['pages'] ?? null) || $preset['pages'] === []) {
            throw new InvalidArgumentException('The preset has no pages.');
        }

        return $this->normalise($template['key'], $kind, is_array($preset['theme'] ?? null) ? $preset['theme'] : [], $preset['pages'], $options);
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

    private function normalise(string $templateKey, string $kind, array $theme, array $pages, array $options): array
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
        $prepare = fn (array $sections): array => $this->walker->mapValues($sections, static function (Field $field, mixed $value) use ($resolve): mixed {
            if ($field->type === 'link') {
                return $resolve($value);
            }

            // Presets carry sample art ("demo:name") only; a media id would point at another site's picture.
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

<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\Tenant;
use App\Site\Sections\LegacyContext;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionValidator;
use App\Support\RichText;

/**
 * Moves an old single-page `presentation` (the old design form's keys) into the page
 * builder's structure: the template's preset with the owner's words, pictures, accent,
 * announcement and footer put in their places. The draft and the live snapshot are converted
 * separately, so a published site stays published with the same content.
 *
 * Pictures: $importMedia(string $publicDiskPath) turns an old upload into a media id (or a
 * "demo:name" sample picture); without it, or when it returns null, the picture field is empty.
 */
final class PresentationConverter
{
    public function __construct(
        private readonly SitePresets $presets,
        private readonly TemplateRegistry $templates,
        private readonly Registry $registry,
        private readonly SectionValidator $sections,
        private readonly ThemeValidator $themes,
    ) {}

    /**
     * @param  array{draft?: ?array, published?: ?array}  $presentation
     * @return array{theme: array, published_theme: ?array, pages: list<array>}  for PresetInstaller::install
     */
    public function convert(Tenant $site, array $presentation, ?callable $importMedia = null): array
    {
        $draft = self::content($presentation['draft'] ?? null);
        $published = self::content($presentation['published'] ?? null);
        $base = $draft ?? $published ?? [];
        $key = $this->templateKey($site, $base);
        $kind = (string) $site->site_type;
        $preset = $this->presets->buildOrFallback($key, $kind, ['brand' => $this->brand($site, $base), 'email' => $base['contact_email'] ?? null]);
        $ids = array_map(static fn (array $p): int => (int) $p['id'], $preset['pages']);

        $out = ['theme' => $preset['theme'], 'published_theme' => null, 'pages' => []];
        if ($draft !== null || $published !== null) {
            $out['theme'] = $this->theme($site, $preset['theme'], $draft ?? $published, $ids, $importMedia);
        }
        $publishedHome = null;
        foreach ($preset['pages'] as $page) {
            if ($page['kind'] === 'home' && $published !== null) {
                $publishedHome = $this->home($site, $page['sections'], $published, $ids, $importMedia);
            }
        }
        if ($published !== null) {
            $out['published_theme'] = $this->theme($site, $preset['theme'], $published, $ids, $importMedia);
            // Only the home page goes live on conversion, so the live menus keep the old site's
            // links to sections of the home page instead of pointing at unpublished pages.
            $out['published_theme']['menus'] = $this->homeAnchorMenus($site, $published, $key, $publishedHome ?? []);
            $out['published_theme'] = $this->themes->validate($out['published_theme'], $kind, $ids);
        }
        foreach ($preset['pages'] as $page) {
            if ($page['kind'] === 'home') {
                $original = $page['sections'];
                if ($draft !== null || $published !== null) {
                    $page['sections'] = $this->home($site, $original, $draft ?? $published, $ids, $importMedia);
                }
                $page['published'] = $publishedHome;
            } else {
                $page['published'] = null;
            }
            $out['pages'][] = $page;
        }

        return $out;
    }

    /**
     * Header and footer menus built from the old site's fixed links (Shop/Work, About, Contact),
     * keeping only those whose anchor exists on the converted home page.
     *
     * @param  list<array>  $homeSections
     */
    private function homeAnchorMenus(Tenant $site, array $content, string $templateKey, array $homeSections): array
    {
        $anchors = [];
        foreach ($homeSections as $section) {
            $anchor = match ($section['type'] ?? '') {
                'featured-products' => 'shop',
                'projects' => 'work',
                'contact' => 'contact',
                default => (string) ($section['settings']['anchor'] ?? ''),
            };
            if ($anchor !== '') {
                $anchors[$anchor] = true;
            }
        }
        $template = $this->templates->get($templateKey, (string) $site->site_type) ?? ['key' => $templateKey];
        $items = array_values(array_filter(
            LegacyContext::menu($site, $content, $template, '/'),
            static fn (array $item): bool => isset($anchors[ltrim((string) strstr((string) ($item['link']['url'] ?? ''), '#'), '#')]),
        ));

        return ['header' => $items, 'footer' => $items];
    }

    private static function content(mixed $value): ?array
    {
        return is_array($value) && $value !== [] ? $value : null;
    }

    private function templateKey(Tenant $site, array $content): string
    {
        $kind = (string) $site->site_type;
        foreach ([$content['template_key'] ?? null, $site->template_key ?? null] as $candidate) {
            if (is_string($candidate) && $this->templates->get($candidate, $kind)) {
                return $candidate;
            }
        }

        return (string) array_key_first($this->templates->allFor($kind));
    }

    private function brand(Tenant $site, array $content): string
    {
        $brand = trim((string) ($content['brand_name'] ?? ''));

        return mb_substr($brand !== '' ? $brand : (string) $site->store_name, 0, 80);
    }

    private function theme(Tenant $site, array $theme, array $content, array $pageIds, ?callable $importMedia): array
    {
        $accent = $content['accent_token'] ?? 'template';
        $theme['accent_token'] = is_string($accent) && ($accent === 'template' || array_key_exists($accent, TemplateRegistry::ACCENTS)) ? $accent : 'template';

        $brand = $this->brand($site, $content);
        $header = &$theme['sections']['header']['settings'];
        $header['brand'] = $brand;
        $header['logo'] = $this->media($content['logo_path'] ?? null, $importMedia);
        $header['layout'] = ($content['header_style'] ?? 'classic') === 'centered' ? 'centered' : 'classic';
        unset($header);

        $text = trim((string) ($content['announcement_text'] ?? ''));
        $announcement = &$theme['sections']['announcement']['settings'];
        $announcement['text'] = mb_substr($text, 0, 140);
        $announcement['enabled'] = $text !== '' && (bool) ($content['show_announcement'] ?? true);
        unset($announcement);

        $footer = &$theme['sections']['footer']['settings'];
        $footer['heading'] = $brand;
        $footer['text'] = mb_substr(trim((string) ($content['footer_text'] ?? '')), 0, 280);
        $footer['email'] = mb_substr(trim((string) ($content['contact_email'] ?? '')), 0, 254);
        unset($footer);
        // The old design had no social links; the preset's are placeholders, not the owner's.
        $theme['sections']['footer']['blocks'] = [];

        $theme['seo']['title'] = mb_substr($brand, 0, ThemeValidator::MAX_SEO_TITLE);
        $theme['seo']['description'] = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($content['intro'] ?? ''))), 0, ThemeValidator::MAX_SEO_DESCRIPTION);

        return $this->themes->validate($theme, (string) $site->site_type, $pageIds);
    }

    /** @param list<array> $sections */
    private function home(Tenant $site, array $sections, array $content, array $pageIds, ?callable $importMedia): array
    {
        $heroIndex = null;
        $aboutIndex = null;
        foreach ($sections as $i => $section) {
            if ($heroIndex === null && $section['type'] === 'hero') {
                $heroIndex = $i;
            }
            if ($section['type'] === 'rich-text' && ($aboutIndex === null || ($section['settings']['anchor'] ?? '') === 'about')) {
                $aboutIndex = $aboutIndex !== null && ($sections[$aboutIndex]['settings']['anchor'] ?? '') === 'about' ? $aboutIndex : $i;
            }
        }
        if ($heroIndex === null) {
            array_unshift($sections, $this->registry->make('hero'));
            $heroIndex = 0;
            $aboutIndex = $aboutIndex === null ? null : $aboutIndex + 1;
        }

        $hero = &$sections[$heroIndex]['settings'];
        $hero['heading'] = mb_substr(trim((string) ($content['headline'] ?? '')), 0, 140) ?: ($hero['heading'] ?? $this->brand($site, $content));
        $hero['text'] = mb_substr(trim((string) ($content['intro'] ?? '')), 0, 360);
        $hero['image'] = $this->media($content['hero_image_path'] ?? null, $importMedia);
        $hero['focus_x'] = max(0, min(100, (int) ($content['hero_focus_x'] ?? 50)));
        $hero['focus_y'] = max(0, min(100, (int) ($content['hero_focus_y'] ?? 50)));
        $hero['height'] = max(280, min(700, (int) ($content['hero_height'] ?? 440)));
        $hero['fit'] = ($content['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
        unset($hero);

        $about = trim((string) ($content['about'] ?? ''));
        if ($aboutIndex === null && $about !== '') {
            $section = $this->registry->make('rich-text');
            $sections[] = $section;
            $aboutIndex = array_key_last($sections);
        }
        if ($aboutIndex !== null) {
            if ($about !== '') {
                $sections[$aboutIndex]['settings']['body'] = RichText::fromPlain($about);
            }
            if (($sections[$aboutIndex]['settings']['anchor'] ?? '') === '') {
                $sections[$aboutIndex]['settings']['anchor'] = 'about';
            }
            $sections[$aboutIndex]['hidden'] = ! (bool) ($content['show_about'] ?? true);
        }

        // Any section with a contact email field (e.g. a contact section) gets the old address.
        $email = mb_substr(trim((string) ($content['contact_email'] ?? '')), 0, 254);
        foreach ($sections as $i => $section) {
            $field = $this->registry->get($section['type'])?->field('email');
            if ($field && $field->type === 'text' && $email !== '') {
                $sections[$i]['settings']['email'] = mb_substr($email, 0, (int) ($field->max() ?? 254));
            }
        }

        return $this->sections->page(array_values($sections), (string) $site->site_type, $pageIds);
    }

    /** A media id, a "demo:name" sample picture, or null. */
    private function media(mixed $path, ?callable $importMedia): int|string|null
    {
        if (! is_string($path) || $path === '' || $importMedia === null) {
            return null;
        }
        $value = $importMedia($path);
        if (is_int($value) && $value > 0) {
            return $value;
        }

        return is_string($value) && preg_match('/^demo:[a-z0-9-]{1,60}$/', $value) ? $value : null;
    }
}

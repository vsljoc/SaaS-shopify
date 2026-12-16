<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\SiteTemplate;
use Illuminate\Support\Facades\Schema;

/**
 * Site templates (design/notes/TEMPLATES.md). A template row names a style, the design family the
 * storefront CSS knows (body[data-template="<style>"]), and may override its colours; its preset
 * (pages, theme, pictures) is read by SitePresets.
 *
 * A manifest is what the renderer needs: key, style, category (kind), name, description, version,
 * theme colours (style colours with the template's palette applied), fonts, thumbnail (path under
 * public/), status, builtin. Rows are read once per instance (the class is bound scoped).
 *
 *   get()         any template of the kind: sites keep working when their template is hidden.
 *   selectable()  only templates in the gallery: what a new site or a template switch may use.
 *   allFor()      the gallery for a kind, in order.
 */
final class TemplateRegistry
{
    /**
     * Contrast-checked accent presets. Each value is dark enough for white
     * button/label text (WCAG AA). 'template' keeps the template's own accent.
     */
    public const ACCENTS = [
        'forest' => '#075b50',
        'navy' => '#194c71',
        'plum' => '#623044',
        'teal' => '#0f6b6b',
        'sunset' => '#a23b1e',
        'berry' => '#7b1e52',
        'slate' => '#37474f',
    ];

    /** The design families; keys are the old template keys so the storefront CSS stays as it is. */
    public const STYLES = [
        'ecommerce-modern-store' => [
            'kind' => 'ecommerce', 'name' => 'Modern', 'label' => 'Modern Store',
            'description' => 'Sans-serif type, square product cards, a product-first home page.',
            'theme' => ['canvas' => '#f7f9f7', 'ink' => '#182623', 'accent' => '#075b50', 'surface' => '#ffffff', 'display' => 'system-ui'],
            'blocks' => ['announcement', 'hero', 'collection', 'story', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/ecommerce-modern-store.png',
        ],
        'ecommerce-editorial-boutique' => [
            'kind' => 'ecommerce', 'name' => 'Editorial', 'label' => 'Editorial Boutique',
            'description' => 'A serif display face, tall pictures and a centred header.',
            'theme' => ['canvas' => '#faf6f1', 'ink' => '#302423', 'accent' => '#623044', 'surface' => '#fffdf9', 'display' => 'Georgia'],
            'blocks' => ['announcement', 'hero', 'story', 'collection', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400;0,9..144,500;0,9..144,600;1,9..144,400&family=Instrument+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/ecommerce-editorial-boutique.png',
        ],
        'dynamic-business-professional' => [
            'kind' => 'dynamic_website', 'name' => 'Business', 'label' => 'Business Professional',
            'description' => 'Plain sans-serif type, wide pictures and clear service lists.',
            'theme' => ['canvas' => '#f4f7fa', 'ink' => '#182b3b', 'accent' => '#194c71', 'surface' => '#ffffff', 'display' => 'system-ui'],
            'blocks' => ['hero', 'proof', 'services', 'projects', 'story', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/dynamic-business-professional.png',
        ],
        'dynamic-creative-portfolio' => [
            'kind' => 'dynamic_website', 'name' => 'Creative', 'label' => 'Creative Portfolio',
            'description' => 'Large serif headlines, square corners and room around the work.',
            'theme' => ['canvas' => '#f8f5ed', 'ink' => '#25221f', 'accent' => '#493e77', 'surface' => '#fffdf8', 'display' => 'Georgia'],
            'blocks' => ['hero', 'portfolio', 'story', 'services', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@400;500;600;700&display=swap',
            'thumbnail' => 'images/templates/dynamic-creative-portfolio.png',
        ],
        'hotel-grand-atlas' => [
            'kind' => 'dynamic_website', 'name' => 'Grand Atlas', 'label' => 'Grand Atlas',
            'description' => 'Immersive hotel collection with a full-width photographic hero.',
            'theme' => ['canvas' => '#faf8f4', 'ink' => '#1e3635', 'accent' => '#8c5e22', 'surface' => '#ffffff', 'display' => 'Georgia'],
            'blocks' => ['hero', 'story', 'services', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500&family=DM+Sans:wght@400;500;600&display=swap',
            'thumbnail' => 'images/templates/hotel-grand-atlas.svg',
        ],
        'hotel-house-of-noor' => [
            'kind' => 'dynamic_website', 'name' => 'House of Noor', 'label' => 'House of Noor',
            'description' => 'An editorial hotel brand with one or many locations.',
            'theme' => ['canvas' => '#fbf7f0', 'ink' => '#2d2430', 'accent' => '#994832', 'surface' => '#ffffff', 'display' => 'Georgia'],
            'blocks' => ['hero', 'story', 'services', 'contact'],
            'fonts' => 'https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500&family=DM+Sans:wght@400;500;600&display=swap',
            'thumbnail' => 'images/templates/hotel-house-of-noor.svg',
        ],
    ];

    /** The four templates that come with the platform (rows seeded by the site_templates migration). */
    private const BUILTINS = [
        'ecommerce-modern-store' => ['Modern Store', 'A crisp, product-first storefront.', 10],
        'ecommerce-editorial-boutique' => ['Editorial Boutique', 'An editorial setting for a focused collection.', 20],
        'dynamic-business-professional' => ['Business Professional', 'A direct, service-led business website.', 10],
        'dynamic-creative-portfolio' => ['Creative Portfolio', 'A typographic showcase for creative work.', 20],
        'hotel-grand-atlas' => ['Grand Atlas Hotels', 'A hotel collection with flexible colours, locations, rooms and booking requests.', 30],
        'hotel-house-of-noor' => ['House of Noor Hotels', 'A personal hotel brand with one or many locations and booking requests.', 40],
    ];

    /** @var array<string, array>|null key => manifest */
    private ?array $manifests = null;

    /** Gallery templates of a kind, keyed by template key, in gallery order. */
    public function allFor(string $category): array
    {
        return array_filter($this->all(), static fn (array $t): bool => $t['category'] === $category && $t['status'] === 'published');
    }

    /** Every template of a kind (drafts and hidden ones included), keyed by key. */
    public function everyFor(string $category): array
    {
        return array_filter($this->all(), static fn (array $t): bool => $t['category'] === $category);
    }

    public function get(string $key, string $category): ?array
    {
        $template = $this->all()[$key] ?? null;

        return $template && $template['category'] === $category ? $template : null;
    }

    /** A template a new site may start from, or a site may switch to: only gallery templates. */
    public function selectable(string $key, string $category): ?array
    {
        $template = $this->get($key, $category);

        return $template && $template['status'] === 'published' ? $template : null;
    }

    /** Any template, whatever its kind. */
    public function find(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    public function forContent(array $content, string $category): ?array
    {
        $template = $this->get($content['template_key'] ?? '', $category);
        if (! $template) {
            return null;
        }
        $token = $content['accent_token'] ?? 'template';
        $template['theme']['accent'] = self::ACCENTS[$token] ?? $template['theme']['accent'];

        return $template;
    }

    /** @return array<string, array> style key => style */
    public static function styles(): array
    {
        return self::STYLES;
    }

    public static function style(string $key): ?array
    {
        return self::STYLES[$key] ?? null;
    }

    /** The manifest for a row (also used by the console for templates of any status). */
    public static function manifest(SiteTemplate $row): array
    {
        $styleKey = isset(self::STYLES[$row->style]) ? $row->style : 'ecommerce-modern-store';
        $style = self::STYLES[$styleKey];
        $theme = $style['theme'];
        foreach (['canvas', 'ink', 'accent', 'surface'] as $role) {
            $value = is_array($row->palette) ? ($row->palette[$role] ?? null) : null;
            if (is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value)) {
                $theme[$role] = strtolower($value);
            }
        }

        return [
            'id' => (int) $row->id,
            'key' => $row->key,
            'style' => $styleKey,
            'category' => $row->kind,
            'name' => $row->name,
            'description' => (string) $row->description,
            'version' => (string) $row->version,
            'status' => $row->status,
            'builtin' => (bool) $row->builtin,
            'based_on' => $row->based_on,
            'theme' => $theme,
            'palette_custom' => is_array($row->palette) && $row->palette !== [],
            'blocks' => $style['blocks'],
            'fonts' => $style['fonts'],
            'thumbnail' => $row->thumbnail_path ? 'storage/'.ltrim($row->thumbnail_path, '/') : $style['thumbnail'],
            'workspace_tenant_id' => $row->workspace_tenant_id,
        ];
    }

    /** Forget the loaded rows (after the console changes a template). */
    public function refresh(): void
    {
        $this->manifests = null;
    }

    /** @return array<string, array> */
    private function all(): array
    {
        if ($this->manifests !== null) {
            return $this->manifests;
        }
        // Before the site_templates migration (or on a database without it): the built-ins.
        if (! Schema::connection(config('tenancy.database.central_connection'))->hasTable('site_templates')) {
            return $this->manifests = self::builtinManifests();
        }
        $rows = SiteTemplate::query()->orderBy('sort_order')->orderBy('name')->get(SiteTemplate::LIST_COLUMNS);
        $out = [];
        foreach ($rows as $row) {
            $out[$row->key] = self::manifest($row);
        }

        return $this->manifests = $out;
    }

    /** Before the site_templates migration has run: the built-ins, from code. */
    private static function builtinManifests(): array
    {
        $out = [];
        foreach (self::BUILTINS as $key => [$name, $description, $order]) {
            $row = new SiteTemplate([
                'key' => $key, 'kind' => self::STYLES[$key]['kind'], 'name' => $name, 'description' => $description,
                'style' => $key, 'status' => 'published', 'version' => 1, 'sort_order' => $order, 'builtin' => true,
            ]);
            $out[$key] = self::manifest($row);
        }
        uasort($out, static fn (array $a, array $b): int => [self::BUILTINS[$a['key']][2], $a['name']] <=> [self::BUILTINS[$b['key']][2], $b['name']]);

        return $out;
    }
}

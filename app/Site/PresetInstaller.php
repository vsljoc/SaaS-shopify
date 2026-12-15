<?php

declare(strict_types=1);

namespace App\Site;

use App\Site\Sections\Field;
use Illuminate\Database\ConnectionInterface;

/**
 * Writes a built preset (SitePresets::build / buildOrFallback, or a converted presentation) into
 * the site's tables on the given connection: one row per page, then the sections with the preset's
 * temporary page ids replaced by the new row ids, then the theme document in site_settings.
 *
 * The connection must already point at the tenant schema: the provisioning transaction (central
 * connection with a transaction-local search path) or the initialised `tenant` connection.
 * Run it inside a transaction.
 *
 * A template's pictures ("asset:<name>" values) become media rows: TemplateAssets::copyToSite()
 * copies the files first (outside the tenant context) and passes the rows to install(), which
 * inserts them and puts their ids in place of the asset values. Assets without a row are dropped.
 */
final class PresetInstaller
{
    public function __construct(private readonly SectionWalker $walker) {}

    /**
     * @param  array{theme: array, pages: list<array>, published_theme?: ?array}  $preset
     *         Each page: {id, title, slug, kind, seo_title?, seo_description?, sections, published?: ?list}
     * @param  array<string, array>  $mediaRows  asset name => site_media values (TemplateAssets::copyToSite)
     * @return array<int, int> preset page id => stored page id
     */
    public function install(ConnectionInterface $db, array $preset, ?int $publishedBy = null, array $mediaRows = []): array
    {
        $now = now();
        $preset = $this->withMediaRows($db, $preset, $mediaRows, $publishedBy);
        $map = [];
        foreach (array_values($preset['pages']) as $order => $page) {
            $map[(int) $page['id']] = (int) $db->table('site_pages')->insertGetId([
                'title' => $page['title'],
                'slug' => $page['slug'],
                'kind' => $page['kind'],
                'visible' => true,
                'draft' => '[]',
                'seo_title' => $page['seo_title'] ?? '',
                'seo_description' => $page['seo_description'] ?? '',
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($preset['pages'] as $page) {
            $id = $map[(int) $page['id']];
            $published = array_key_exists('published', $page) && is_array($page['published'])
                ? $this->remapSections($page['published'], $map) : null;
            $db->table('site_pages')->where('id', $id)->update([
                'draft' => json_encode($this->remapSections($page['sections'], $map), JSON_THROW_ON_ERROR),
                'draft_saved_at' => $now,
                'published' => $published === null ? null : json_encode($published, JSON_THROW_ON_ERROR),
                'published_at' => $published === null ? null : $now,
            ]);
            if ($published !== null) {
                $db->table('site_revisions')->insert([
                    'page_id' => $id, 'document' => json_encode($published, JSON_THROW_ON_ERROR),
                    'published_by' => $publishedBy, 'created_at' => $now,
                ]);
            }
        }

        $publishedTheme = isset($preset['published_theme']) && is_array($preset['published_theme'])
            ? $this->remapTheme($preset['published_theme'], $map) : null;
        $document = [
            'draft' => $this->remapTheme($preset['theme'], $map),
            'draft_saved_at' => $now->toIso8601String(),
            'published' => $publishedTheme,
            'published_at' => $publishedTheme === null ? null : $now->toIso8601String(),
        ];
        $db->table('site_settings')->updateOrInsert(['key' => 'theme'], ['value' => json_encode($document, JSON_THROW_ON_ERROR)]);
        if ($publishedTheme !== null) {
            $db->table('site_revisions')->insert([
                'page_id' => null, 'document' => json_encode($publishedTheme, JSON_THROW_ON_ERROR),
                'published_by' => $publishedBy, 'created_at' => $now,
            ]);
        }

        return $map;
    }

    /**
     * Inserts the copied template pictures as media rows and puts their ids in place of the
     * preset's "asset:<name>" values (also used when a template is applied to an existing site).
     *
     * @param  array<string, array>  $mediaRows  asset name => site_media values (TemplateAssets::copyToSite)
     */
    public function withMediaRows(ConnectionInterface $db, array $preset, array $mediaRows, ?int $uploadedBy = null): array
    {
        return $this->withMedia($preset, $this->insertMedia($db, $mediaRows, $uploadedBy));
    }

    /**
     * @param  array<string, array>  $rows
     * @return array<string, int> asset name => media id
     */
    private function insertMedia(ConnectionInterface $db, array $rows, ?int $uploadedBy): array
    {
        $ids = [];
        $now = now();
        foreach ($rows as $name => $row) {
            $ids[(string) $name] = (int) $db->table('site_media')->insertGetId([
                'path' => $row['path'],
                'name' => $row['name'] ?? null,
                'widths' => json_encode((object) ($row['widths'] ?? []), JSON_THROW_ON_ERROR),
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'bytes' => (int) ($row['bytes'] ?? 0),
                'mime' => (string) ($row['mime'] ?? 'image/webp'),
                'alt' => (string) ($row['alt'] ?? ''),
                'uploaded_by' => $uploadedBy,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $ids;
    }

    /**
     * Puts media ids in place of "asset:<name>" image values (pages, published pages, theme).
     *
     * @param  array<string, int>  $ids
     */
    private function withMedia(array $preset, array $ids): array
    {
        $map = fn (array $sections): array => $this->walker->mapValues($sections, static function (Field $field, mixed $value) use ($ids): mixed {
            if ($field->type !== 'image' || ! is_string($value) || ! str_starts_with($value, 'asset:')) {
                return $value;
            }

            return $ids[substr($value, 6)] ?? null;
        });
        foreach ($preset['pages'] as $i => $page) {
            $preset['pages'][$i]['sections'] = $map(is_array($page['sections'] ?? null) ? $page['sections'] : []);
            if (isset($page['published']) && is_array($page['published'])) {
                $preset['pages'][$i]['published'] = $map($page['published']);
            }
        }
        foreach (['theme', 'published_theme'] as $key) {
            if (! isset($preset[$key]) || ! is_array($preset[$key])) {
                continue;
            }
            foreach (is_array($preset[$key]['sections'] ?? null) ? $preset[$key]['sections'] : [] as $type => $section) {
                if (is_array($section)) {
                    $preset[$key]['sections'][$type] = $map([['type' => $type] + $section])[0];
                    unset($preset[$key]['sections'][$type]['type']);
                    if (array_key_exists('type', $section)) {
                        $preset[$key]['sections'][$type]['type'] = $section['type'];
                    }
                }
            }
        }

        return $preset;
    }

    /** @param array<int, int> $map */
    public function remapSections(array $sections, array $map): array
    {
        return $this->walker->mapValues($sections, static function (Field $field, mixed $value) use ($map): mixed {
            if ($field->type !== 'link' || ! is_array($value) || ($value['kind'] ?? null) !== 'page') {
                return $value;
            }
            $id = $map[(int) ($value['page'] ?? 0)] ?? null;

            return $id === null ? ['kind' => 'none', 'page' => null, 'url' => null] : ['kind' => 'page', 'page' => $id, 'url' => null];
        });
    }

    /** @param array<int, int> $map */
    public function remapTheme(array $theme, array $map): array
    {
        foreach ($theme['sections'] ?? [] as $key => $section) {
            $theme['sections'][$key] = $this->remapSections([['type' => $key] + $section], $map)[0];
        }
        $walk = function (array $items) use (&$walk, $map): array {
            foreach ($items as $i => $item) {
                $link = $item['link'] ?? null;
                if (is_array($link) && ($link['kind'] ?? null) === 'page') {
                    $id = $map[(int) ($link['page'] ?? 0)] ?? null;
                    $items[$i]['link'] = $id === null ? ['kind' => 'none', 'page' => null, 'url' => null] : ['kind' => 'page', 'page' => $id, 'url' => null];
                }
                $items[$i]['children'] = $walk(is_array($item['children'] ?? null) ? $item['children'] : []);
            }

            return $items;
        };
        foreach ($theme['menus'] ?? [] as $menu => $items) {
            $theme['menus'][$menu] = $walk(is_array($items) ? $items : []);
        }

        return $theme;
    }
}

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
 */
final class PresetInstaller
{
    public function __construct(private readonly SectionWalker $walker) {}

    /**
     * @param  array{theme: array, pages: list<array>, published_theme?: ?array}  $preset
     *         Each page: {id, title, slug, kind, seo_title?, seo_description?, sections, published?: ?list}
     * @return array<int, int> preset page id => stored page id
     */
    public function install(ConnectionInterface $db, array $preset, ?int $publishedBy = null): array
    {
        $now = now();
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

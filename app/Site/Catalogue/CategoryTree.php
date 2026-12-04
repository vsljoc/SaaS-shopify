<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Models\Tenant\SiteCategory;

/**
 * The store's visible category tree, read in one query: a category is public when it and every
 * category above it are visible. Each node knows its full path below /shop ("cloth/wear/kurtas"),
 * its parent and its visible children in the owner's order. Hidden branches are left out entirely.
 *
 * @phpstan-type Node array{id: int, parent_id: ?int, name: string, slug: string, path: string, depth: int,
 *     tagline: string, description: string, image_media_id: ?int, banner_media_id: ?int, show_in_menu: bool,
 *     featured: bool, sort_order: int, seo_title: string, seo_description: string, children: list<int>}
 */
final class CategoryTree
{
    /**
     * @param  array<int, array>  $nodes  id => node (public only)
     * @param  list<int>  $roots  top-level ids in order
     */
    private function __construct(private readonly array $nodes, private readonly array $roots) {}

    public static function empty(): self
    {
        return new self([], []);
    }

    /** Call inside the tenant context. */
    public static function load(): self
    {
        $rows = SiteCategory::query()->toBase()
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'tagline', 'description', 'image_media_id', 'banner_media_id',
                'show_in_menu', 'featured', 'visible', 'depth', 'sort_order', 'seo_title', 'seo_description']);

        return self::fromRows($rows->map(static fn (object $row) => (array) $row)->all());
    }

    /**
     * Builds the tree from plain rows (ordered by sort_order, name). Rows need: id, parent_id, name,
     * slug, visible and optionally the other columns.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function fromRows(array $rows): self
    {
        $byParent = [];
        $all = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $parent = isset($row['parent_id']) && $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
            $all[$id] = [
                'id' => $id,
                'parent_id' => $parent,
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'path' => '',
                'depth' => 0,
                'tagline' => (string) ($row['tagline'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'image_media_id' => isset($row['image_media_id']) && $row['image_media_id'] !== null ? (int) $row['image_media_id'] : null,
                'banner_media_id' => isset($row['banner_media_id']) && $row['banner_media_id'] !== null ? (int) $row['banner_media_id'] : null,
                'show_in_menu' => self::bool($row['show_in_menu'] ?? true),
                'featured' => self::bool($row['featured'] ?? false),
                'visible' => self::bool($row['visible'] ?? true),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'seo_title' => (string) ($row['seo_title'] ?? ''),
                'seo_description' => (string) ($row['seo_description'] ?? ''),
                'children' => [],
            ];
            $byParent[$parent ?? 0][] = $id;
        }

        // Walk down from the roots: only visible nodes under visible parents survive (depth ≤ 3,
        // which also stops any accidental cycle).
        $nodes = [];
        $roots = [];
        $walk = function (int $parentKey, ?array $parent, int $depth) use (&$walk, &$nodes, &$roots, $byParent, $all): void {
            if ($depth > SiteCategory::MAX_DEPTH) {
                return;
            }
            foreach ($byParent[$parentKey] ?? [] as $id) {
                $node = $all[$id];
                if (! $node['visible']) {
                    continue;
                }
                $node['depth'] = $depth;
                $node['path'] = $parent ? $parent['path'].'/'.$node['slug'] : $node['slug'];
                unset($node['visible']);
                $nodes[$id] = $node;
                if ($parent) {
                    $nodes[$parent['id']]['children'][] = $id;
                } else {
                    $roots[] = $id;
                }
                $walk($id, $node, $depth + 1);
            }
        };
        $walk(0, null, 0);

        return new self($nodes, $roots);
    }

    public function isEmpty(): bool
    {
        return $this->nodes === [];
    }

    /** @return array|null a public node */
    public function node(int $id): ?array
    {
        return $this->nodes[$id] ?? null;
    }

    /** The node at a path of slugs from the top ("cloth", "wear", "kurtas"), or null. */
    public function byPath(array $slugs): ?array
    {
        $candidates = $this->roots;
        $found = null;
        foreach ($slugs as $slug) {
            $found = null;
            foreach ($candidates as $id) {
                if ($this->nodes[$id]['slug'] === $slug) {
                    $found = $this->nodes[$id];
                    break;
                }
            }
            if ($found === null) {
                return null;
            }
            $candidates = $found['children'];
        }

        return $found;
    }

    public function path(int $id): ?string
    {
        return isset($this->nodes[$id]) ? $this->nodes[$id]['path'] : null;
    }

    /** Top-level categories in order. @return list<array> */
    public function roots(bool $menuOnly = false): array
    {
        return $this->list($this->roots, $menuOnly);
    }

    /** @return list<array> */
    public function children(int $id, bool $menuOnly = false): array
    {
        return $this->list($this->nodes[$id]['children'] ?? [], $menuOnly);
    }

    /** Parent first up to the root, returned root first. @return list<array> */
    public function ancestors(int $id): array
    {
        $out = [];
        $node = $this->nodes[$id] ?? null;
        while ($node && $node['parent_id'] !== null && isset($this->nodes[$node['parent_id']])) {
            $node = $this->nodes[$node['parent_id']];
            array_unshift($out, $node);
        }

        return $out;
    }

    /** The category and every public category below it. @return list<int> */
    public function descendantIds(int $id): array
    {
        if (! isset($this->nodes[$id])) {
            return [];
        }
        $out = [];
        $stack = [$id];
        while ($stack !== []) {
            $current = array_pop($stack);
            $out[] = $current;
            foreach ($this->nodes[$current]['children'] as $child) {
                $stack[] = $child;
            }
        }

        return $out;
    }

    /** Featured categories in tree order. @return list<array> */
    public function featured(): array
    {
        return array_values(array_filter($this->all(), static fn (array $n) => $n['featured']));
    }

    /** Every public category, depth-first in the owner's order. @return list<array> */
    public function all(): array
    {
        $out = [];
        $add = function (array $ids) use (&$add, &$out): void {
            foreach ($ids as $id) {
                $out[] = $this->nodes[$id];
                $add($this->nodes[$id]['children']);
            }
        };
        $add($this->roots);

        return $out;
    }

    /** "Cloth › Wear › Kurtas" for pickers. */
    public function label(int $id): ?string
    {
        if (! isset($this->nodes[$id])) {
            return null;
        }

        return implode(' › ', array_merge(array_column($this->ancestors($id), 'name'), [$this->nodes[$id]['name']]));
    }

    /** @param list<int> $ids @return list<array> */
    private function list(array $ids, bool $menuOnly): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (! $menuOnly || $this->nodes[$id]['show_in_menu']) {
                $out[] = $this->nodes[$id];
            }
        }

        return $out;
    }

    private static function bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) $value;
    }
}

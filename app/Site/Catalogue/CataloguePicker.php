<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteCollection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The editor's lists for category and collection pickers (link fields, menu links and the
 * category, categories and collection fields): every category in tree order with its full path
 * ("Cloth › Wear › Kurtas") and whether shoppers can see it, and every collection with its status.
 * Call inside the tenant context; a store without the catalogue tables gets empty lists.
 */
final class CataloguePicker
{
    /** @return array{categories: list<array{id: int, name: string, label: string, depth: int, visible: bool}>, collections: list<array{id: int, name: string, slug: string, status: string}>} */
    public static function forCurrentTenant(): array
    {
        try {
            $schema = DB::connection('tenant')->getSchemaBuilder();
            if (! $schema->hasTable('site_categories') || ! $schema->hasTable('site_collections')) {
                return ['categories' => [], 'collections' => []];
            }
        } catch (Throwable) {
            return ['categories' => [], 'collections' => []];
        }

        $rows = SiteCategory::query()->toBase()->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'visible']);
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[$row->parent_id === null ? 0 : (int) $row->parent_id][] = $row;
        }
        $categories = [];
        $walk = function (int $parent, array $trail, bool $visible, int $depth) use (&$walk, &$categories, $byParent): void {
            if ($depth > SiteCategory::MAX_DEPTH) {
                return;
            }
            foreach ($byParent[$parent] ?? [] as $row) {
                $path = [...$trail, (string) $row->name];
                $shown = $visible && (bool) $row->visible;
                $categories[] = ['id' => (int) $row->id, 'name' => (string) $row->name, 'label' => implode(' › ', $path), 'depth' => $depth, 'visible' => $shown];
                $walk((int) $row->id, $path, $shown, $depth + 1);
            }
        };
        $walk(0, [], true, 0);

        $collections = SiteCollection::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'status'])
            ->map(static fn (SiteCollection $c) => ['id' => (int) $c->id, 'name' => (string) $c->name, 'slug' => (string) $c->slug, 'status' => (string) $c->status])
            ->values()->all();

        return ['categories' => $categories, 'collections' => $collections];
    }
}

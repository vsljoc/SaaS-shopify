<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\Tenant;
use App\Services\SiteMediaService;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * The sample products (stores) or projects (websites) a new site starts with, so it looks like the
 * template's preview instead of opening with empty product and project sections. They are the same
 * samples the preview shows: the template's own (its pack or release) or the built-in ones of its
 * style. Each is published and marked `sample`, so the owner sees what is sample content and can
 * remove all of it in one go (Products / Projects → Remove samples).
 *
 * Pictures: a template picture ("asset:<name>") is already in the site's media library (copied with
 * the preset); built-in demo art (images/demo/<name>.svg) is copied to the site's files first.
 */
final class StarterContent
{
    public const MAX = 12;

    /** Sections that show the site's projects. */
    private const PROJECT_SECTIONS = ['projects', 'featured-project', 'proof'];

    /**
     * The samples for this template and kind: products for a store, projects for a website.
     *
     * @return list<array{name?: string, title?: string, description?: string, summary?: string, price_minor?: int, compare_at_minor?: ?int, stock_quantity?: int, image: ?string}>
     */
    public function samples(array $preset, string $templateKey, string $kind): array
    {
        if (! config('starter.samples', true)) {
            return [];
        }
        $list = $kind === 'ecommerce' ? 'products' : 'projects';
        // A store always needs something in its shop; a website only gets projects when one of its
        // pages shows them (a restaurant or stays site has no use for an architect's case studies).
        if ($kind !== 'ecommerce' && ! $this->showsProjects($preset)) {
            return [];
        }
        $own = $preset['samples'][$list] ?? null;
        if (is_array($own) && $own !== []) {
            return array_slice(array_values(array_filter($own, 'is_array')), 0, self::MAX);
        }
        $style = (string) (app(TemplateRegistry::class)->get($templateKey, $kind)['style'] ?? $templateKey);
        $out = [];
        foreach (TemplateDemo::for($style)[$list] as $sample) {
            $art = is_string($sample->image_url ?? null) && preg_match('#/images/demo/([a-z0-9-]{1,60})\.svg$#', $sample->image_url, $m) ? 'demo:'.$m[1] : null;
            $out[] = $kind === 'ecommerce'
                ? ['name' => (string) $sample->name, 'description' => (string) $sample->description, 'price_minor' => (int) $sample->price_minor,
                    'compare_at_minor' => null, 'stock_quantity' => (int) $sample->stock_quantity, 'image' => $art]
                : ['title' => (string) $sample->title, 'summary' => (string) $sample->summary, 'image' => $art];
        }

        return array_slice($out, 0, self::MAX);
    }

    private function showsProjects(array $preset): bool
    {
        foreach ($preset['pages'] ?? [] as $page) {
            foreach ($page['sections'] ?? [] as $section) {
                if (in_array($section['type'] ?? '', self::PROJECT_SECTIONS, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Copies the built-in demo art the samples use into the site's files. Outside the tenant context.
     *
     * @return array{paths: array<string, string>, files: list<string>} art name => stored path
     */
    public function copyArt(Tenant $site, array $samples): array
    {
        if (tenancy()->initialized) {
            throw new LogicException('Sample art must be copied outside the tenant context.');
        }
        $paths = $files = [];
        $disk = Storage::disk('public');
        foreach ($samples as $sample) {
            $value = $sample['image'] ?? null;
            if (! is_string($value) || ! preg_match('/^demo:([a-z0-9-]{1,60})$/', $value, $m) || isset($paths[$m[1]])) {
                continue;
            }
            $source = public_path('images/demo/'.$m[1].'.svg');
            if (! is_file($source)) {
                continue;
            }
            $target = SiteMediaService::directory($site).'/samples/'.$m[1].'.svg';
            $disk->put($target, (string) file_get_contents($source));
            $paths[$m[1]] = $files[] = $target;
        }

        return ['paths' => $paths, 'files' => $files];
    }

    /**
     * Writes the samples on a connection that points at the site's schema (inside its transaction),
     * after PresetInstaller put the template pictures in site_media.
     *
     * @param  array<string, array>  $mediaRows  template pictures (TemplateAssets::copyToSite rows)
     * @param  array<string, string>  $artPaths  copyArt()['paths']
     * @return int how many were written
     */
    public function seed(ConnectionInterface $db, string $kind, array $samples, array $mediaRows, array $artPaths): int
    {
        $table = $kind === 'ecommerce' ? 'site_products' : 'site_projects';
        if (! $db->getSchemaBuilder()->hasTable($table) || ! $db->getSchemaBuilder()->hasColumn($table, 'sample')
            || $db->table($table)->exists()) {
            return 0;
        }
        $now = now();
        $count = count($samples);
        $slugs = [];
        // Written last to first, so the template's first sample has the highest id and the newest
        // date: lists ordered either way ("newest first", id descending) keep the template's order.
        $ordered = array_values($samples);
        for ($i = count($ordered) - 1; $i >= 0; $i--) {
            $sample = $ordered[$i];
            [$path, $mediaId] = $this->picture($db, $sample['image'] ?? null, $mediaRows, $artPaths);
            $at = $now->copy()->subSeconds($i);
            $name = mb_substr(trim((string) ($sample[$kind === 'ecommerce' ? 'name' : 'title'] ?? '')), 0, $kind === 'ecommerce' ? 160 : 160);
            if ($name === '') {
                continue;
            }
            $base = Str::slug($name) ?: 'sample';
            $base = substr($base, 0, 90);
            $slug = $base;
            for ($n = 2; in_array($slug, $slugs, true); $n++) {
                $slug = $base.'-'.$n;
            }
            $slugs[] = $slug;

            if ($kind !== 'ecommerce') {
                $db->table('site_projects')->insert([
                    'slug' => $slug, 'title' => $name, 'summary' => mb_substr((string) ($sample['summary'] ?? ''), 0, 360), 'body' => mb_substr((string) ($sample['body'] ?? ''), 0, 4000),
                    'status' => 'published', 'image_path' => $path, 'sample' => true, 'created_at' => $at, 'updated_at' => $at,
                ]);
                continue;
            }
            $price = max(0, (int) ($sample['price_minor'] ?? 0));
            $compare = isset($sample['compare_at_minor']) && (int) $sample['compare_at_minor'] > $price ? (int) $sample['compare_at_minor'] : null;
            $stock = max(0, (int) ($sample['stock_quantity'] ?? 0));
            $description = (string) ($sample['description'] ?? '');
            $id = (int) $db->table('site_products')->insertGetId([
                'slug' => $slug, 'name' => $name, 'description' => $description, 'short_description' => mb_substr($description, 0, 300),
                'price_minor' => $price, 'compare_at_minor' => $compare, 'currency' => 'INR', 'stock_quantity' => $stock,
                'status' => 'published', 'image_path' => $path, 'tags' => '[]', 'details' => '[]', 'featured' => $i < 4,
                'seo_title' => '', 'seo_description' => '', 'sample' => true, 'created_at' => $at, 'updated_at' => $at,
            ]);
            // Every product sells through a variant; a product without options has one, "Default".
            $db->table('site_product_variants')->insert([
                'product_id' => $id, 'sku' => null, 'title' => 'Default', 'option_values' => '{}', 'price_minor' => null,
                'compare_at_minor' => null, 'stock_quantity' => $stock, 'is_active' => true, 'media_id' => null, 'position' => 0,
                'created_at' => $at, 'updated_at' => $at,
            ]);
            if ($mediaId !== null) {
                $db->table('site_product_images')->insert([
                    'product_id' => $id, 'media_id' => $mediaId, 'alt' => mb_substr($name, 0, 200), 'sort_order' => 0,
                    'created_at' => $at, 'updated_at' => $at,
                ]);
            }
        }

        return $count;
    }

    /** @return array{0: ?string, 1: ?int} stored path and media id of a sample's picture */
    private function picture(ConnectionInterface $db, mixed $value, array $mediaRows, array $artPaths): array
    {
        if (is_string($value) && str_starts_with($value, 'asset:') && isset($mediaRows[substr($value, 6)]['path'])) {
            $path = (string) $mediaRows[substr($value, 6)]['path'];
            $id = $db->table('site_media')->where('path', $path)->value('id');

            return [$path, $id !== null ? (int) $id : null];
        }
        if (is_string($value) && preg_match('/^demo:([a-z0-9-]{1,60})$/', $value, $m) && isset($artPaths[$m[1]])) {
            return [$artPaths[$m[1]], null];
        }

        return [null, null];
    }
}

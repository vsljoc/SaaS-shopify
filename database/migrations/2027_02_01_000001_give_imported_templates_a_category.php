<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Gallery categories by line of work, for the category list on the new site page. Templates imported
 * from a pack used to have no category: they get the one their pack names, or the one of their kind,
 * as new imports do. Templates made in the console keep what was chosen there.
 */
return new class extends Migration
{
    private const CATEGORIES = [
        ['Food and restaurants', 'food'], ['Photography and film', 'photography-film'],
        ['Astrology and spiritual', 'astrology-spiritual'], ['Health, beauty and fitness', 'health-beauty'],
        ['Home and property', 'home-property'], ['Travel and stays', 'travel-stays'],
        ['Creators and personal sites', 'creators-personal'], ['Schools and classes', 'education'],
        ['Business and events', 'business-events'], ['Fashion and jewellery', 'fashion-jewellery'],
        ['Art and gifts', 'art-gifts'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::CATEGORIES as $i => [$name, $slug]) {
            // One with this name or slug may have been made in the console already.
            DB::table('template_categories')->insertOrIgnore(['name' => $name, 'slug' => $slug, 'sort_order' => 40 + $i * 10, 'created_at' => $now, 'updated_at' => $now]);
        }
        $ids = DB::table('template_categories')->pluck('id', 'slug');
        foreach ($this->imported()->pluck('key') as $key) {
            $file = resource_path('template-packs/'.basename($key).'/template.json');
            $slug = is_file($file) ? (json_decode((string) file_get_contents($file), true)['category'] ?? null) : null;
            if (is_string($slug) && isset($ids[$slug])) {
                DB::table('site_templates')->where('key', $key)->update(['template_category_id' => $ids[$slug]]);
            }
        }
        foreach (['ecommerce' => 'online-stores', 'dynamic_website' => 'websites'] as $kind => $slug) {
            if (isset($ids[$slug])) {
                $this->imported()->where('kind', $kind)->update(['template_category_id' => $ids[$slug]]);
            }
        }
    }

    /** Templates that came from a pack and have no category. */
    private function imported(): Builder
    {
        return DB::table('site_templates')->where('builtin', false)->whereNull('template_category_id')
            ->whereExists(fn ($query) => $query->from('site_template_versions')
                ->whereColumn('site_template_versions.template_id', 'site_templates.id')
                ->where('site_template_versions.version', 1)->where('note', 'like', 'Imported from a template pack%'));
    }

    public function down(): void
    {
        // All stays: which templates had no category, and which categories were made in the console, is not recorded.
    }
};

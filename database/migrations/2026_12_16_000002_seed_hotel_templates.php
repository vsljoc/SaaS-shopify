<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $category = DB::table('template_categories')->where('slug', 'hotel-booking')->value('id');
        $now = now();
        foreach ([
            ['hotel-grand-atlas', 'Grand Atlas Hotels', 'A hotel collection with flexible colours, locations, rooms and booking requests.', 'gold teal olive terracotta orange', 30],
            ['hotel-house-of-noor', 'House of Noor Hotels', 'A personal hotel brand with one or many locations and booking requests.', 'amber ink forest clay coast copper plum rose', 40],
        ] as [$key, $name, $description, $tags, $order]) {
            DB::table('site_templates')->updateOrInsert(['key' => $key], [
                'kind' => 'dynamic_website', 'template_category_id' => $category,
                'color_tags' => $tags, 'name' => $name, 'description' => $description,
                'style' => $key, 'status' => 'published', 'version' => 1, 'sort_order' => $order,
                'builtin' => true, 'released_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('site_templates')->whereIn('key', ['hotel-grand-atlas', 'hotel-house-of-noor'])->delete();
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 60)->unique();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });
        Schema::table('site_templates', function (Blueprint $table): void {
            $table->foreignId('template_category_id')->nullable()->after('kind')
                ->constrained('template_categories')->nullOnDelete();
            $table->string('color_tags', 200)->default('');
            $table->index(['status', 'template_category_id', 'sort_order']);
        });

        $now = now();
        foreach ([['Online stores', 'online-stores', 10], ['Websites', 'websites', 20], ['Hotel booking', 'hotel-booking', 30]] as [$name, $slug, $order]) {
            DB::table('template_categories')->insert(['name' => $name, 'slug' => $slug, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now]);
        }
        $stores = DB::table('template_categories')->where('slug', 'online-stores')->value('id');
        $websites = DB::table('template_categories')->where('slug', 'websites')->value('id');
        DB::table('site_templates')->where('kind', 'ecommerce')->update(['template_category_id' => $stores]);
        DB::table('site_templates')->where('kind', 'dynamic_website')->update(['template_category_id' => $websites]);
        foreach ([
            'ecommerce-modern-store' => 'forest green teal',
            'ecommerce-editorial-boutique' => 'plum purple cream',
            'dynamic-business-professional' => 'navy blue white',
            'dynamic-creative-portfolio' => 'purple ivory cream',
        ] as $key => $tags) {
            DB::table('site_templates')->where('key', $key)->update(['color_tags' => $tags]);
        }
    }

    public function down(): void
    {
        Schema::table('site_templates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('template_category_id');
            $table->dropColumn('color_tags');
        });
        Schema::dropIfExists('template_categories');
    }
};

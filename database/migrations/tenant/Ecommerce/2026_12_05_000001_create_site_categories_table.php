<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Category tree (up to four levels, e.g. Vastra > Sarees > Chanderi) and which products sit in
 * which categories. A product may belong to several categories; one is its primary category for
 * breadcrumbs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('site_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 80);
            $table->string('tagline', 160)->default('');
            $table->text('description')->default('');
            $table->unsignedBigInteger('image_media_id')->nullable();
            $table->unsignedBigInteger('banner_media_id')->nullable();
            $table->boolean('show_in_menu')->default(true);
            $table->boolean('featured')->default(false);
            $table->boolean('visible')->default(true);
            $table->unsignedSmallInteger('depth')->default(0);
            $table->integer('sort_order')->default(0);
            $table->string('seo_title', 70)->default('');
            $table->string('seo_description', 160)->default('');
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
        });
        // Slugs are unique among siblings; the full path (/shop/vastra/sarees) is the address.
        DB::statement('create unique index site_categories_sibling_slug on site_categories (coalesce(parent_id, 0), slug)');
        DB::statement("alter table site_categories add constraint site_categories_slug_check check (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        DB::statement('alter table site_categories add constraint site_categories_depth_check check (depth between 0 and 3)');
        DB::statement('alter table site_categories add constraint site_categories_not_own_parent check (parent_id is null or parent_id <> id)');

        Schema::create('site_category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained('site_categories')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('site_products')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->integer('sort_order')->default(0);
            $table->primary(['category_id', 'product_id']);
            $table->index('product_id');
        });
        DB::statement('create unique index site_category_product_one_primary on site_category_product (product_id) where is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('site_category_product');
        Schema::dropIfExists('site_categories');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product depth: a picture gallery, options (Colour, Size) and variants with their own SKU,
 * price, stock and picture. Every product has at least one variant; products without options
 * have a single "Default" variant. site_products.stock_quantity stays as the total of its active
 * variants so listings can show stock without a join.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_products', function (Blueprint $table) {
            $table->string('short_description', 300)->default('');
            $table->unsignedBigInteger('compare_at_minor')->nullable();
            $table->jsonb('tags')->default('[]');
            $table->jsonb('details')->default('[]');
            $table->boolean('featured')->default(false);
            $table->string('seo_title', 70)->default('');
            $table->string('seo_description', 160)->default('');
        });
        DB::statement("alter table site_products add constraint site_products_tags_check check (jsonb_typeof(tags) = 'array')");
        DB::statement("alter table site_products add constraint site_products_details_check check (jsonb_typeof(details) = 'array')");
        DB::statement('alter table site_products add constraint site_products_compare_at_check check (compare_at_minor is null or compare_at_minor > price_minor)');

        Schema::create('site_product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('site_products')->cascadeOnDelete();
            $table->unsignedBigInteger('media_id');
            $table->string('alt', 200)->default('');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'media_id']);
            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('site_product_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('site_products')->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('position')->default(0);
            // [{"label":"Indigo","swatch":"#2e3a5c"}, …]; swatch is optional.
            $table->jsonb('values')->default('[]');
            $table->timestamps();
            $table->unique(['product_id', 'name']);
        });
        DB::statement('alter table site_product_options add constraint site_product_options_values_check check (jsonb_typeof("values") = \'array\')');

        Schema::create('site_product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('site_products')->cascadeOnDelete();
            $table->string('sku', 64)->nullable()->unique();
            $table->string('title', 160)->default('Default');
            // {"Colour":"Indigo","Size":"M"}; {} for the default variant.
            $table->jsonb('option_values')->default('{}');
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->unsignedBigInteger('compare_at_minor')->nullable();
            $table->integer('stock_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('media_id')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'position']);
        });
        DB::statement('alter table site_product_variants add constraint site_product_variants_stock_check check (stock_quantity >= 0)');
        DB::statement("alter table site_product_variants add constraint site_product_variants_values_check check (jsonb_typeof(option_values) = 'object')");

        // Existing products: one default variant carrying their stock.
        DB::statement("insert into site_product_variants (product_id, title, option_values, stock_quantity, is_active, position, created_at, updated_at)
            select id, 'Default', '{}'::jsonb, greatest(stock_quantity, 0), true, 0, now(), now() from site_products");
    }

    public function down(): void
    {
        Schema::dropIfExists('site_product_variants');
        Schema::dropIfExists('site_product_options');
        Schema::dropIfExists('site_product_images');
        DB::statement('alter table site_products drop constraint if exists site_products_tags_check');
        DB::statement('alter table site_products drop constraint if exists site_products_details_check');
        DB::statement('alter table site_products drop constraint if exists site_products_compare_at_check');
        Schema::table('site_products', function (Blueprint $table) {
            $table->dropColumn(['short_description', 'compare_at_minor', 'tags', 'details', 'featured', 'seo_title', 'seo_description']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Hand-picked product sets in the owner's order: "New arrivals", "Wedding edit", "Under ₹2,000". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_collections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 80)->unique();
            $table->text('description')->default('');
            $table->unsignedBigInteger('image_media_id')->nullable();
            $table->string('status', 20)->default('draft');
            $table->integer('sort_order')->default(0);
            $table->string('seo_title', 70)->default('');
            $table->string('seo_description', 160)->default('');
            $table->timestamps();
        });
        DB::statement("alter table site_collections add constraint site_collections_slug_check check (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        DB::statement("alter table site_collections add constraint site_collections_status_check check (status in ('draft', 'published'))");

        Schema::create('site_collection_product', function (Blueprint $table) {
            $table->foreignId('collection_id')->constrained('site_collections')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('site_products')->cascadeOnDelete();
            $table->integer('sort_order')->default(0);
            $table->primary(['collection_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_collection_product');
        Schema::dropIfExists('site_collections');
    }
};

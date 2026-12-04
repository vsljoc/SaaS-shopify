<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pages of the page builder. `draft` and `published` hold the ordered section lists; title, slug,
 * visibility and SEO fields apply immediately. Exactly one `home` page (slug '') per site: the
 * partial unique index allows at most one and the service never deletes or demotes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('slug', 80)->unique();
            $table->string('kind', 8)->default('page');
            $table->boolean('visible')->default(true);
            $table->jsonb('draft')->default('[]');
            $table->jsonb('published')->nullable();
            $table->string('seo_title', 70)->default('');
            $table->string('seo_description', 160)->default('');
            $table->integer('sort_order')->default(0);
            $table->timestamp('draft_saved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['sort_order', 'id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("alter table site_pages add constraint site_pages_kind_check check (kind in ('home', 'page'))");
            DB::statement("alter table site_pages add constraint site_pages_slug_check check ((kind = 'home' and slug = '') or (kind = 'page' and slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'))");
            DB::statement("alter table site_pages add constraint site_pages_home_visible_check check (kind <> 'home' or visible)");
            DB::statement("alter table site_pages add constraint site_pages_draft_check check (jsonb_typeof(draft) = 'array')");
            DB::statement("alter table site_pages add constraint site_pages_published_check check (published is null or jsonb_typeof(published) = 'array')");
            DB::statement("create unique index site_pages_one_home on site_pages (kind) where kind = 'home'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_pages');
    }
};

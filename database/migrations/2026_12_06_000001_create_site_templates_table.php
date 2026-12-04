<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Templates as data (design/notes/TEMPLATES.md). A template is a style (one of the four design
 * families the storefront CSS knows), optional palette overrides and a preset: the pages, theme,
 * menus and pictures a new site starts with. The platform owner edits a template in a workspace
 * site with the normal editor and releases versions of it; every release is kept.
 *
 * The four templates that used to live in code become built-in rows. Their preset stays in
 * resources/templates/<key>.json (preset null) until the first release from the editor.
 */
return new class extends Migration
{
    private const BUILTINS = [
        ['ecommerce-modern-store', 'ecommerce', 'Modern Store', 'A crisp, product-first storefront.', 10],
        ['ecommerce-editorial-boutique', 'ecommerce', 'Editorial Boutique', 'An editorial setting for a focused collection.', 20],
        ['dynamic-business-professional', 'dynamic_website', 'Business Professional', 'A direct, service-led business website.', 10],
        ['dynamic-creative-portfolio', 'dynamic_website', 'Creative Portfolio', 'A typographic showcase for creative work.', 20],
    ];

    public function up(): void
    {
        Schema::create('site_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('kind', 20);
            $table->string('name', 60);
            $table->string('description', 200)->default('');
            $table->string('style', 60);
            $table->jsonb('palette')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(0);
            $table->jsonb('preset')->nullable();
            $table->string('thumbnail_path', 255)->nullable();
            $table->string('workspace_tenant_id')->nullable()->unique();
            $table->string('based_on', 40)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('builtin')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->foreign('workspace_tenant_id')->references('id')->on('tenants')->nullOnDelete();
            $table->index(['kind', 'status', 'sort_order']);
        });
        DB::statement("alter table site_templates add constraint site_templates_kind_check check (kind in ('ecommerce', 'dynamic_website'))");
        DB::statement("alter table site_templates add constraint site_templates_status_check check (status in ('draft', 'published', 'hidden'))");
        DB::statement("alter table site_templates add constraint site_templates_key_check check (key ~ '^[a-z][a-z0-9-]{2,39}$')");
        DB::statement("alter table site_templates add constraint site_templates_preset_check check (preset is null or jsonb_typeof(preset) = 'object')");

        Schema::create('site_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('site_templates')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->jsonb('preset');
            $table->string('note', 200)->default('');
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['template_id', 'version']);
        });

        $now = now();
        foreach (self::BUILTINS as [$key, $kind, $name, $description, $order]) {
            DB::table('site_templates')->insert([
                'key' => $key, 'kind' => $kind, 'name' => $name, 'description' => $description,
                'style' => $key, 'status' => 'published', 'version' => 1, 'sort_order' => $order,
                'builtin' => true, 'released_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_template_versions');
        Schema::dropIfExists('site_templates');
    }
};

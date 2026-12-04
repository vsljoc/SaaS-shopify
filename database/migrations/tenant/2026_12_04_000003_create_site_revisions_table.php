<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per publish of a document: a page's section list (page_id set) or the theme document
 * (page_id null). The service keeps the newest 30 per document. `published_by` is a central user id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->nullable()->constrained('site_pages')->cascadeOnDelete();
            $table->jsonb('document');
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['page_id', 'id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("alter table site_revisions add constraint site_revisions_document_check check (jsonb_typeof(document) in ('array', 'object'))");
            DB::statement('create index site_revisions_theme_index on site_revisions (id) where page_id is null');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_revisions');
    }
};

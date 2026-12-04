<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The site's picture library. Files live on the central public disk under
 * sites/{tenantId}/media/; `path` is the largest WebP copy and `widths` maps each stored width to
 * its path ({"400": "...", "800": "..."}). `uploaded_by` is a central user id (no foreign key:
 * users live in the central schema).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_media', function (Blueprint $table) {
            $table->id();
            $table->string('path', 255)->unique();
            $table->jsonb('widths')->default('{}');
            $table->integer('width');
            $table->integer('height');
            $table->bigInteger('bytes')->default(0);
            $table->string('mime', 40);
            $table->string('alt', 200)->default('');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("alter table site_media add constraint site_media_size_check check (width > 0 and height > 0 and bytes >= 0)");
            DB::statement("alter table site_media add constraint site_media_widths_check check (jsonb_typeof(widths) = 'object')");
            DB::statement("alter table site_media add constraint site_media_mime_check check (mime in ('image/webp', 'image/jpeg', 'image/png'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_media');
    }
};

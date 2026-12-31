<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How long new stock takes to arrive, and how long it should last: what "when to reorder" is worked out from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_settings', function (Blueprint $t) {
            $t->foreignUuid('workspace_id')->primary()->constrained('workspaces')->cascadeOnDelete();
            $t->unsignedSmallInteger('lead_days');
            $t->unsignedSmallInteger('cover_days');
            $t->timestamps();
        });
        // Only for products that take longer or shorter than the rest.
        Schema::table('inv_items', function (Blueprint $t) {
            $t->unsignedSmallInteger('lead_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inv_items', fn (Blueprint $t) => $t->dropColumn('lead_days'));
        Schema::dropIfExists('inv_settings');
    }
};

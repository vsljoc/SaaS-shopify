<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A picture a visitor attached to a form (a custom order's photo), on the site's private disk. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_leads', function (Blueprint $table) {
            $table->string('attachment', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_leads', function (Blueprint $table) {
            $table->dropColumn('attachment');
        });
    }
};

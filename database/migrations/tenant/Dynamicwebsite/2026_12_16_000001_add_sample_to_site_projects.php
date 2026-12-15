<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marks the template's sample projects a new website starts with (App\Site\StarterContent). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_projects', function (Blueprint $table) {
            $table->boolean('sample')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('site_projects', function (Blueprint $table) {
            $table->dropColumn('sample');
        });
    }
};

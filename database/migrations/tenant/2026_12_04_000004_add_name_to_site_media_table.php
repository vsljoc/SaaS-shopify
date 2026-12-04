<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The picture's original file name, shown in the editor's media library (null for imports made before). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_media', function (Blueprint $table) {
            $table->string('name', 255)->nullable()->after('path');
        });
    }

    public function down(): void
    {
        Schema::table('site_media', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};

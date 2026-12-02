<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('store_name')->nullable();
            $table->string('slug', 63)->nullable()->unique();
            $table->string('platform_host', 253)->nullable()->unique();
            $table->string('site_type')->nullable();
            $table->string('status')->nullable()->index();
            $table->uuid('incident_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropUnique(['platform_host']);
            $table->dropIndex(['status']);
            $table->dropColumn(['store_name', 'slug', 'platform_host', 'site_type', 'status', 'incident_id']);
        });
    }
};

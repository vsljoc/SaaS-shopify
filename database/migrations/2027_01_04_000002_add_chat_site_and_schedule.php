<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_deployments', function (Blueprint $t) {
            // One of the owner's own Studio sites: shown there without a script or a DNS record. One chatbot per site.
            $t->string('tenant_id')->nullable()->unique();
            // Saved calendar hours used instead of the chatbot's own hours.
            $t->unsignedBigInteger('schedule_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_deployments', function (Blueprint $t) {
            $t->dropUnique(['tenant_id']);
            $t->dropIndex(['schedule_id']);
            $t->dropColumn(['tenant_id', 'schedule_id']);
        });
    }
};

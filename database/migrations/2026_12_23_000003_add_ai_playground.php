<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_credentials', function (Blueprint $t) {
            $t->boolean('knowledge_consent')->default(false);
        });
        Schema::table('ai_requests', function (Blueprint $t) {
            $t->uuid('assistant_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_requests', fn (Blueprint $t) => $t->dropColumn('assistant_id'));
        Schema::table('ai_credentials', fn (Blueprint $t) => $t->dropColumn('knowledge_consent'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistants', function (Blueprint $t) {
            $t->text('instructions')->nullable();
            // Off by default: contact details saved before this existed were never shown to visitors.
            $t->boolean('share_contact')->default(false);
        });
        Schema::table('ai_deployments', function (Blueprint $t) {
            $t->string('title', 60)->nullable();
            $t->string('subtitle', 120)->nullable();
            $t->string('launcher_label', 40)->nullable();
            $t->string('accent', 7)->nullable();
            $t->string('ask_phone', 10)->default('off');
            $t->text('fields')->nullable();
        });
        Schema::table('ai_chats', function (Blueprint $t) {
            $t->string('visitor_phone', 40)->nullable();
            $t->text('visitor_fields')->nullable();
        });
        Schema::table('ai_requests', function (Blueprint $t) {
            // Which chat an AI reply was for, so its cost survives a new visitor session.
            $t->uuid('chat_id')->nullable()->index();
        });
        Schema::table('ai_knowledge_versions', function (Blueprint $t) {
            $t->string('source_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_knowledge_versions', fn (Blueprint $t) => $t->dropColumn('source_url'));
        Schema::table('ai_requests', function (Blueprint $t) {
            $t->dropIndex(['chat_id']);
            $t->dropColumn('chat_id');
        });
        Schema::table('ai_chats', fn (Blueprint $t) => $t->dropColumn(['visitor_phone', 'visitor_fields']));
        Schema::table('ai_deployments', fn (Blueprint $t) => $t->dropColumn(['title', 'subtitle', 'launcher_label', 'accent', 'ask_phone', 'fields']));
        Schema::table('ai_assistants', fn (Blueprint $t) => $t->dropColumn(['instructions', 'share_contact']));
    }
};

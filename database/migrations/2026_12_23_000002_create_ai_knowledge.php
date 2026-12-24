<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistants', function (Blueprint $t) {
            $t->unsignedInteger('knowledge_revision')->default(0);
            $t->uuid('active_release_id')->nullable();
        });
        Schema::create('ai_knowledge_sources', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assistant_id')->constrained('ai_assistants')->restrictOnDelete();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->string('title', 150);
            $t->uuid('latest_version_id')->nullable();
            $t->string('audience', 16)->default('editor');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'revoked_at']);
        });
        Schema::create('ai_knowledge_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('source_id')->constrained('ai_knowledge_sources')->restrictOnDelete();
            $t->unsignedInteger('number');
            $t->string('title', 150);
            $t->string('audience', 16);
            $t->string('format', 16);
            $t->string('filename', 200)->nullable();
            $t->longText('original'); // Base64 payload; never publicly served or used as a path.
            $t->longText('body')->nullable();
            $t->text('metadata')->nullable();
            $t->string('status', 20)->default('processing');
            $t->string('error', 300)->nullable();
            $t->unsignedBigInteger('stored_bytes');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['source_id', 'number']);
            $t->index(['status', 'created_at']);
        });
        Schema::create('ai_knowledge_releases', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assistant_id')->constrained('ai_assistants')->restrictOnDelete();
            $t->unsignedInteger('number');
            $t->unsignedInteger('draft_revision');
            $t->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->unique(['assistant_id', 'number']);
            $t->unique(['assistant_id', 'draft_revision']);
        });
        Schema::create('ai_knowledge_release_items', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('release_id')->constrained('ai_knowledge_releases')->restrictOnDelete();
            $t->foreignUuid('source_id')->constrained('ai_knowledge_sources')->restrictOnDelete();
            $t->foreignUuid('version_id')->constrained('ai_knowledge_versions')->restrictOnDelete();
            $t->unique(['release_id', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge_release_items');
        Schema::dropIfExists('ai_knowledge_releases');
        Schema::dropIfExists('ai_knowledge_versions');
        Schema::dropIfExists('ai_knowledge_sources');
        Schema::table('ai_assistants', function (Blueprint $t) {
            $t->dropColumn(['knowledge_revision', 'active_release_id']);
        });
    }
};

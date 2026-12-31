<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The AI connector (design/notes/MCP.md): a person's keys, what they were used for, and their own templates. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            // A key: its first part, and SHA-256 of all of it. The key itself is shown once and never stored.
            $t->string('prefix', 20)->nullable()->unique();
            $t->string('key_hash', 64)->nullable();
            // An app connected by sign-in instead: its id. Its tokens are in mcp_tokens.
            $t->string('client_id', 300)->nullable();
            // Changes with the person's password, so a new password stops every older key.
            $t->string('password_stamp', 64);
            $t->json('scopes');
            // Null = every site of this person; otherwise only these.
            $t->json('site_ids')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('last_used_at')->nullable();
            $t->string('last_used_ip', 45)->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'revoked_at']);
        });

        // Sign-in for AI apps: apps that registered themselves, codes on their way to an app, and tokens (all as SHA-256).
        Schema::create('mcp_clients', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 80);
            $t->json('redirect_uris');
            $t->timestamp('created_at');
            $t->timestamp('connected_at')->nullable();
        });
        Schema::create('mcp_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code_hash', 64)->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('client_id', 300);
            $t->string('client_name', 80);
            $t->string('redirect_uri', 500);
            $t->string('challenge', 43);
            $t->string('password_stamp', 64);
            $t->json('scopes');
            $t->json('site_ids')->nullable();
            $t->unsignedSmallInteger('days');
            // Set once the code was used.
            $t->foreignId('key_id')->nullable()->constrained('mcp_keys')->cascadeOnDelete();
            $t->timestamp('expires_at')->index();
            $t->timestamp('created_at');
        });
        Schema::create('mcp_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('key_id')->constrained('mcp_keys')->cascadeOnDelete();
            $t->string('kind', 10);
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at')->index();
            $t->timestamp('used_at')->nullable();
            $t->timestamp('created_at');
        });

        // Which tool was used, when and on what site. Never what was sent or answered.
        Schema::create('mcp_activity', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('key_id')->constrained('mcp_keys')->cascadeOnDelete();
            $t->string('tool', 60);
            $t->string('site_id', 36)->nullable();
            $t->boolean('ok');
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at');
            $t->index(['user_id', 'id']);
            $t->index('created_at');
        });

        Schema::create('user_templates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $t->string('kind', 20);
            $t->string('name', 60);
            $t->string('description', 200)->default('');
            // The gallery template whose design family and colours it is drawn with.
            $t->string('look', 40);
            // Same document as site_templates.preset; pictures are this template's own copies.
            $t->jsonb('preset');
            $t->timestamps();
            $t->index(['owner_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_templates');
        Schema::dropIfExists('mcp_activity');
        Schema::dropIfExists('mcp_tokens');
        Schema::dropIfExists('mcp_codes');
        Schema::dropIfExists('mcp_clients');
        Schema::dropIfExists('mcp_keys');
    }
};

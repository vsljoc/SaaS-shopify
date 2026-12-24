<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credentials', function (Blueprint $t) {
            $t->id();
            $t->string('label', 100);
            $t->string('provider', 24);
            $t->text('secret');
            $t->boolean('enabled')->default(false);
            $t->boolean('consent')->default(false);
            $t->unsignedInteger('timeout_seconds')->default(15);
            $t->string('health', 40)->default('untested');
            $t->timestamp('cooldown_until')->nullable();
            $t->timestamps();
        });
        Schema::create('ai_models', function (Blueprint $t) {
            $t->id();
            $t->foreignId('credential_id')->constrained('ai_credentials')->restrictOnDelete();
            $t->string('label', 100);
            $t->string('model', 100);
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('priority')->default(100);
            $t->unsignedInteger('max_output_tokens')->default(800);
            $t->unsignedBigInteger('input_rate');
            $t->unsignedBigInteger('output_rate');
            $t->unsignedBigInteger('cached_rate');
            $t->unsignedInteger('version')->default(1);
            $t->string('reasoning_effort', 12)->nullable();
            $t->timestamps();
        });
        Schema::create('ai_price_overrides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('model_id')->constrained('ai_models')->restrictOnDelete();
            $t->unsignedBigInteger('input_rate');
            $t->unsignedBigInteger('output_rate');
            $t->unsignedBigInteger('cached_rate');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['user_id', 'model_id']);
        });
        Schema::create('ai_accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->unique()->constrained('workspaces')->restrictOnDelete();
            $t->bigInteger('balance')->default(0);
            $t->bigInteger('reserved')->default(0);
            $t->timestamps();
        });
        Schema::create('ai_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('account_id')->constrained('ai_accounts')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('site_id')->nullable();
            $t->uuid('idempotency_key');
            $t->string('payload_hash', 64);
            $t->string('action', 40);
            $t->string('status', 24);
            $t->bigInteger('reserved');
            $t->bigInteger('charged')->default(0);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('cached_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->string('model', 100)->nullable();
            $t->text('rates')->nullable();
            $t->text('result')->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'user_id', 'idempotency_key']);
            $t->index(['account_id', 'created_at']);
        });
        Schema::create('ai_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('request_id')->constrained('ai_requests')->restrictOnDelete();
            $t->foreignId('model_id')->constrained('ai_models')->restrictOnDelete();
            $t->string('status', 40);
            $t->unsignedInteger('input_tokens')->nullable();
            $t->unsignedInteger('output_tokens')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('ai_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('account_id')->constrained('ai_accounts')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('kind', 24);
            $t->uuid('reference');
            $t->bigInteger('delta');
            $t->bigInteger('balance_after');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['account_id', 'kind', 'reference']);
            $t->index(['account_id', 'created_at']);
        });
        Schema::create('ai_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('action', 50);
            $t->string('target', 100);
            $t->text('details');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['ai_audits', 'ai_ledger', 'ai_attempts', 'ai_requests', 'ai_accounts', 'ai_price_overrides', 'ai_models', 'ai_credentials'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistants', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->string('name', 100);
            $t->string('language', 60)->default('English');
            $t->string('tone', 40)->default('friendly');
            $t->text('purpose');
            $t->string('contact', 250)->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('suspended')->default(false);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['workspace_id', 'active']);
        });
        Schema::create('ai_credit_grants', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('account_id')->constrained('ai_accounts')->restrictOnDelete();
            $t->string('kind', 24);
            $t->string('source', 180);
            $t->bigInteger('remaining');
            $t->bigInteger('reserved')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'source']);
        });
        Schema::create('ai_credit_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('request_id')->constrained('ai_requests')->restrictOnDelete();
            $t->foreignUuid('grant_id')->constrained('ai_credit_grants')->restrictOnDelete();
            $t->bigInteger('amount');
            $t->unique(['request_id', 'grant_id']);
        });
        DB::table('ai_accounts')->orderBy('id')->each(function ($a) {
            if ((int) $a->reserved !== 0) {
                throw new RuntimeException('Drain AI requests before adding grant accounting.');
            }
            if ((int) $a->balance > 0) {
                DB::table('ai_credit_grants')->insert(['id' => (string) Str::uuid(), 'account_id' => $a->id, 'kind' => 'migration', 'source' => 'opening-balance', 'remaining' => $a->balance, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        // Existing plans keep their behavior; new AI resources start disabled until an admin publishes a plan version.
        foreach (['ai.assistants', 'ai.knowledge_bytes', 'ai.sources', 'ai.deployments', 'ai.monthly_credits', 'ai.models.advanced'] as $key) {
            foreach (DB::table('billing_plans')->pluck('id') as $id) {
                DB::table('billing_plan_features')->insertOrIgnore(['plan_id' => $id, 'feature_key' => $key, 'enabled' => false, 'limit_quantity' => 0]);
            }
        }
        Schema::table('ai_models', fn (Blueprint $t) => $t->string('model_group', 16)->default('standard'));
    }

    public function down(): void
    {
        Schema::table('ai_models', fn (Blueprint $t) => $t->dropColumn('model_group'));
        Schema::dropIfExists('ai_credit_allocations');
        Schema::dropIfExists('ai_credit_grants');
        Schema::dropIfExists('ai_assistants');
        DB::table('billing_plan_features')->whereIn('feature_key', ['ai.assistants', 'ai.knowledge_bytes', 'ai.sources', 'ai.deployments', 'ai.monthly_credits', 'ai.models.advanced'])->delete();
    }
};

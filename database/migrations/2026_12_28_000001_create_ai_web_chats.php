<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_deployments', function (Blueprint $t) {
            $t->boolean('ai_replies')->default(true);
            $t->string('ask_name', 10)->default('optional');
            $t->string('ask_email', 10)->default('optional');
            $t->string('handover_message', 500)->nullable();
            $t->json('quick_replies')->nullable();
        });

        // One saved conversation per visitor. Opened only with its secret, which is stored as a hash.
        Schema::create('ai_chats', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('deployment_id')->constrained('ai_deployments')->cascadeOnDelete();
            $t->uuid('workspace_id')->index();
            $t->uuid('widget_session_id')->nullable();
            $t->string('token_hash', 64)->unique();
            $t->string('origin', 255);
            $t->string('page_url', 500)->nullable();
            $t->string('mode', 10)->default('ai');
            $t->string('status', 10)->default('open');
            $t->unsignedBigInteger('assigned_user_id')->nullable()->index();
            $t->string('visitor_name', 120)->nullable();
            $t->string('visitor_email', 190)->nullable();
            $t->timestamp('details_at')->nullable();
            $t->timestamp('needs_person_at')->nullable();
            $t->timestamp('handover_sent_at')->nullable();
            $t->timestamp('ai_typing_at')->nullable();
            $t->timestamp('alerted_at')->nullable();
            $t->timestamp('last_visitor_at')->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::create('ai_chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('chat_id')->constrained('ai_chats')->cascadeOnDelete();
            $t->string('role', 10);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('body');
            $t->json('citations')->nullable();
            $t->uuid('client_id')->nullable();
            $t->timestamp('created_at');
            $t->unique(['chat_id', 'client_id']);
            $t->index(['chat_id', 'id']);
        });

        DB::table('ai_deployments')->update(['quick_replies' => json_encode([
            ['type' => 'message', 'label' => 'I have a question', 'value' => 'I have a question'],
            ['type' => 'person', 'label' => 'Talk to a person', 'value' => ''],
        ])]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_chats ADD CONSTRAINT ai_chats_mode_check CHECK (mode IN ('ai', 'human'))");
            DB::statement("ALTER TABLE ai_chats ADD CONSTRAINT ai_chats_status_check CHECK (status IN ('open', 'closed'))");
            DB::statement("ALTER TABLE ai_chat_messages ADD CONSTRAINT ai_chat_messages_role_check CHECK (role IN ('visitor', 'ai', 'agent', 'system'))");
            DB::statement("ALTER TABLE ai_deployments ADD CONSTRAINT ai_deployments_ask_check CHECK (ask_name IN ('off', 'optional', 'required') AND ask_email IN ('off', 'optional', 'required'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_messages');
        Schema::dropIfExists('ai_chats');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_deployments DROP CONSTRAINT IF EXISTS ai_deployments_ask_check');
        }
        Schema::table('ai_deployments', fn (Blueprint $t) => $t->dropColumn(['ai_replies', 'ask_name', 'ask_email', 'handover_message', 'quick_replies']));
    }
};

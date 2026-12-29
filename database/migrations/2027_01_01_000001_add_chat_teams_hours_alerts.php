<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_deployments', function (Blueprint $t) {
            // {"mon": ["09:00", "18:00"], ...}; a day missing is closed. Null means no hours: always open.
            $t->json('hours')->nullable();
            $t->string('timezone', 64)->nullable();
            $t->string('offline_message', 500)->nullable();
        });

        Schema::create('ai_chat_teams', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('workspace_id')->index();
            $t->string('name', 60);
            // Visitors can choose a public team when they ask for a person.
            $t->boolean('public')->default(true);
            $t->timestamps();
            $t->unique(['workspace_id', 'name']);
        });

        Schema::create('ai_chat_team_members', function (Blueprint $t) {
            $t->foreignUuid('team_id')->constrained('ai_chat_teams')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id')->index();
            $t->primary(['team_id', 'user_id']);
        });

        Schema::table('ai_chats', function (Blueprint $t) {
            $t->uuid('team_id')->nullable()->index();
            $t->timestamp('offline_sent_at')->nullable();
            $t->timestamp('last_agent_at')->nullable();
        });

        Schema::create('ai_chat_alert_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->boolean('email')->default(true);
            $t->boolean('push')->default(true);
            $t->timestamps();
        });

        Schema::create('web_push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->text('endpoint');
            $t->char('endpoint_hash', 64)->unique();
            $t->string('p256dh', 120);
            $t->string('auth', 40);
            $t->string('device', 120)->nullable();
            $t->unsignedSmallInteger('failures')->default(0);
            $t->timestamp('last_sent_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_push_subscriptions');
        Schema::dropIfExists('ai_chat_alert_settings');
        Schema::table('ai_chats', fn (Blueprint $t) => $t->dropColumn(['team_id', 'offline_sent_at', 'last_agent_at']));
        Schema::dropIfExists('ai_chat_team_members');
        Schema::dropIfExists('ai_chat_teams');
        Schema::table('ai_deployments', fn (Blueprint $t) => $t->dropColumn(['hours', 'timezone', 'offline_message']));
    }
};

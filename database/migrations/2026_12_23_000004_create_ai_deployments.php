<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_deployments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('assistant_id')->constrained('ai_assistants')->restrictOnDelete();
            $t->foreignUuid('workspace_id')->constrained('workspaces')->restrictOnDelete();
            $t->string('name', 100);
            $t->string('origin', 255);
            $t->string('verification_token', 80);
            $t->timestamp('verified_at')->nullable();
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('version')->default(1);
            $t->string('greeting', 250);
            $t->string('theme', 20)->default('teal');
            $t->string('position', 10)->default('right');
            $t->unsignedBigInteger('daily_limit');
            $t->unsignedBigInteger('monthly_limit');
            $t->timestamps();
            $t->index(['workspace_id', 'enabled']);
        });
        Schema::create('ai_widget_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('deployment_id')->constrained('ai_deployments')->cascadeOnDelete();
            $t->unsignedInteger('deployment_version');
            $t->timestamp('expires_at')->index();
            $t->timestamp('created_at');
        });
        Schema::table('ai_requests', function (Blueprint $t) {
            // Attribution survives session cleanup; financial records never cascade.
            $t->uuid('deployment_id')->nullable()->index();
            $t->uuid('visitor_session_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_requests', fn (Blueprint $t) => $t->dropColumn(['deployment_id', 'visitor_session_id']));
        Schema::dropIfExists('ai_widget_sessions');
        Schema::dropIfExists('ai_deployments');
    }
};

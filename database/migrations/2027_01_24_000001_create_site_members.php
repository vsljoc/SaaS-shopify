<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may open which site. Until now a team belonged to a workspace, so it also reached the calendar, chats and stock
 * in it. From here on workspace_memberships is only about the account; everybody keeps what they can open today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_members', function (Blueprint $t): void {
            $t->id();
            $t->string('tenant_id');
            $t->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('role', 32);
            $t->timestamps();
            $t->unique(['tenant_id', 'user_id']);
            $t->index(['user_id', 'role']);
        });
        DB::table('site_members')->insertUsing(['tenant_id', 'user_id', 'role', 'created_at', 'updated_at'],
            DB::table('tenants as t')->join('workspace_memberships as m', 'm.workspace_id', '=', 't.workspace_id')->select('t.id', 'm.user_id', 'm.role', 'm.created_at', 'm.updated_at'));
    }

    public function down(): void
    {
        Schema::dropIfExists('site_members');
    }
};

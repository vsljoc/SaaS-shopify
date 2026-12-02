<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('workspace_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32);
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
            $table->index(['user_id', 'workspace_id']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->nullable()->constrained('workspaces')->restrictOnDelete();
        });

        // Existing registry rows each get an explicit workspace and owner membership.
        DB::table('tenants')->orderBy('id')->chunkById(100, function ($tenants): void {
            foreach ($tenants as $tenant) {
                $workspaceId = (string) Str::uuid();
                $now = now();
                DB::table('workspaces')->insert([
                    'id' => $workspaceId,
                    'owner_id' => $tenant->owner_id,
                    'name' => $tenant->store_name ?: 'Legacy site',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('workspace_memberships')->insert([
                    'workspace_id' => $workspaceId,
                    'user_id' => $tenant->owner_id,
                    'role' => 'owner',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('tenants')->where('id', $tenant->id)->update(['workspace_id' => $workspaceId]);
            }
        }, 'id');
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropConstrainedForeignId('workspace_id'));
        Schema::dropIfExists('workspace_memberships');
        Schema::dropIfExists('workspaces');
    }
};

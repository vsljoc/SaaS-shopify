<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Sites as rows in the central table only: enough to connect things to them without building a site. */
trait MakesSites
{
    protected function createSitesTable(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->unsignedBigInteger('owner_id')->nullable();
            $t->uuid('workspace_id')->nullable();
            foreach (['store_name', 'slug', 'platform_host', 'site_type', 'schema_name', 'status', 'incident_id'] as $column) {
                $t->string($column)->nullable();
            }
            $t->json('data')->nullable();
            $t->timestamps();
        });
    }

    /** A live site in its own workspace, as every new site gets. */
    protected function site(User $owner, string $name, array $over = []): Tenant
    {
        $workspace = (string) Str::uuid();
        DB::table('workspaces')->insert(['id' => $workspace, 'owner_id' => $owner->id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_memberships')->insert(['workspace_id' => $workspace, 'user_id' => $owner->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $id = (string) Str::uuid();
        $slug = Str::slug($name);
        DB::table('tenants')->insert(array_replace(['id' => $id, 'owner_id' => $owner->id, 'workspace_id' => $workspace, 'store_name' => $name, 'slug' => $slug,
            'platform_host' => $slug.'.localhost', 'site_type' => 'dynamic_website', 'schema_name' => 'tenant_x', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()], $over));

        return Tenant::query()->findOrFail($id);
    }
}

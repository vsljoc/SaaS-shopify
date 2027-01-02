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
            foreach (['store_name', 'slug', 'platform_host', 'site_type', 'schema_name', 'status', 'incident_id', 'timezone', 'suspended_reason'] as $column) {
                $t->string($column)->nullable();
            }
            $t->timestamp('suspended_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('publish_at')->nullable();
            $t->unsignedBigInteger('publish_by')->nullable();
            $t->string('main_domain')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2027_01_24_000001_create_site_members.php'))->up();
        Schema::create('site_domains', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('booking_page_id')->nullable();
            $t->unsignedBigInteger('workspace_domain_id')->nullable();
            $t->string('domain', 253);
            $t->string('token', 64);
            foreach (['verified_at', 'points_at', 'secure_at', 'checked_at', 'next_check_at'] as $column) {
                $t->timestamp($column)->nullable();
            }
            $t->unsignedSmallInteger('missed')->default(0);
            $t->string('problem', 20)->nullable();
            $t->timestamps();
        });
        Schema::create('workspace_domains', function (Blueprint $t) {
            $t->id();
            $t->uuid('workspace_id');
            $t->string('domain', 253);
            $t->string('token', 64);
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamp('next_check_at')->nullable();
            $t->timestamps();
        });
        if (Schema::hasTable('cal_booking_pages')) {
            Schema::table('cal_booking_pages', fn (Blueprint $t) => $t->string('main_domain')->nullable());
        }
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

        DB::table('site_members')->insert(['tenant_id' => $id, 'user_id' => $owner->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);

        return Tenant::query()->findOrFail($id);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An invitation says which site it is for. Open ones were for the first site of their workspace (that is what they showed). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_invitations', function (Blueprint $t): void {
            $t->string('tenant_id')->nullable()->index();
        });
        if (! Schema::hasColumn('tenants', 'workspace_id')) {
            return;
        }
        foreach (DB::table('workspace_invitations')->distinct()->pluck('workspace_id') as $workspace) {
            $site = DB::table('tenants')->where('workspace_id', $workspace)->orderBy('created_at')->value('id');
            DB::table('workspace_invitations')->where('workspace_id', $workspace)->update(['tenant_id' => $site]);
        }
    }

    public function down(): void
    {
        Schema::table('workspace_invitations', function (Blueprint $t): void {
            $t->dropIndex(['tenant_id']);
            $t->dropColumn('tenant_id');
        });
    }
};

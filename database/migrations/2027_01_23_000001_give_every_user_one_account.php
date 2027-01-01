<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which workspace is somebody's account: the one their calendar, chatbots, stock and plan are in. At most one for each
 * person, and always the same one. It is chosen the first time it is needed (App\Services\Accounts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', fn (Blueprint $t) => $t->unsignedBigInteger('account_user_id')->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $t): void {
            $t->dropUnique(['account_user_id']);
            $t->dropColumn('account_user_id');
        });
    }
};

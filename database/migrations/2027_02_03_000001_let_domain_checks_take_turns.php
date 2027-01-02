<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When each address and domain is looked at next, how often it was missed in a row, and what stands in its way. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_domains', function (Blueprint $t): void {
            $t->timestamp('next_check_at')->nullable()->index();
            $t->unsignedSmallInteger('missed')->default(0);
            $t->string('problem', 20)->nullable();
        });
        Schema::table('workspace_domains', fn (Blueprint $t) => $t->timestamp('next_check_at')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('workspace_domains', function (Blueprint $t): void {
            $t->dropIndex(['next_check_at']);
            $t->dropColumn('next_check_at');
        });
        Schema::table('site_domains', function (Blueprint $t): void {
            $t->dropIndex(['next_check_at']);
            $t->dropColumn(['next_check_at', 'missed', 'problem']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Account email normalization requires PostgreSQL.');
        }

        if (DB::table('users')->selectRaw('lower(trim(email)) as normalized')
            ->groupByRaw('lower(trim(email))')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate normalized account emails before migrating.');
        }

        DB::statement('update users set email = lower(btrim(email)) where email <> lower(btrim(email))');
        DB::statement('create unique index users_email_normalized_unique on users (lower(email))');
        DB::statement('alter table users add constraint users_email_normalized_check check (email = lower(btrim(email)))');
    }

    public function down(): void
    {
        DB::statement('alter table users drop constraint users_email_normalized_check');
        DB::statement('drop index users_email_normalized_unique');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['city', 'state', 'country', 'postal_code'] as $column) {
            $exists = Schema::hasColumn('users', $column);
            Schema::table('users', function (Blueprint $table) use ($column, $exists) {
                if ($exists) {
                    $table->string($column)->nullable()->change();
                } else {
                    $table->string($column)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Legacy records can have unknown addresses, so restoring NOT NULL would lose data.
    }
};

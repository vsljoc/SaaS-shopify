<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Amazon and Flipkart start off for customers from now on (App\Platform\ToolCatalog). Where an account there is connected
 * already it stays on, unless the platform owner switched it off: stock must not stop going out because of an update.
 */
return new class extends Migration
{
    public function up(): void
    {
        $used = DB::table('inv_channels')->whereNull('removed_at')->whereIn('kind', ['amazon', 'flipkart'])->distinct()->orderBy('kind')->pluck('kind')
            ->map(static fn (string $kind): string => 'inventory.'.$kind)->all();
        $value = DB::table('platform_settings')->where('key', 'tools')->value('value');
        $saved = is_string($value) ? (json_decode($value, true) ?: []) : [];
        $keep = array_values(array_diff($used, $saved['off'] ?? [], $saved['on'] ?? []));
        if ($keep === []) {
            return;
        }
        $saved = ['off' => $saved['off'] ?? [], 'on' => [...($saved['on'] ?? []), ...$keep]] + $saved;
        $value === null
            ? DB::table('platform_settings')->insert(['key' => 'tools', 'value' => json_encode($saved, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()])
            : DB::table('platform_settings')->where('key', 'tools')->update(['value' => json_encode($saved, JSON_THROW_ON_ERROR)]);
    }

    /** The switches belong to the platform owner: nothing to take back. */
    public function down(): void {}
};

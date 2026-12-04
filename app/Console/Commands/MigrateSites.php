<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\TenantMigrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs pending tenant migrations on every active site (or one), with the same steps as
 * provisioning: the site's schema on the search path, the base folder plus its category folder,
 * one transaction per site.
 */
class MigrateSites extends Command
{
    protected $signature = 'sites:migrate {--site= : Only this site (id or address, e.g. kora)}';

    protected $description = 'Run pending tenant migrations on every active site';

    public function handle(TenantMigrator $migrator): int
    {
        if (tenancy()->initialized) {
            $this->error('Run this outside any tenant context.');

            return self::FAILURE;
        }
        $sites = self::sites($this->option('site'));
        if ($sites->isEmpty()) {
            $this->warn('No active site matched.');

            return $this->option('site') ? self::FAILURE : self::SUCCESS;
        }

        $central = (new Tenant)->getConnection();
        $failures = 0;
        foreach ($sites as $site) {
            try {
                $output = $central->transaction(fn (): string => $migrator->migrate($central, $site));
                $ran = self::ran($output);
                $this->line(sprintf('%s: %s', $site->slug, $ran === [] ? 'up to date' : count($ran).' migrated ('.implode(', ', $ran).')'));
            } catch (Throwable $failure) {
                $failures++;
                Log::error('Site migration failed', ['tenant_id' => $site->id, 'exception_type' => $failure::class, 'message' => $failure->getMessage()]);
                $this->error(sprintf('%s: failed (%s: %s)', $site->slug, $failure::class, Str::limit($failure->getMessage(), 300)));
            }
        }
        $this->info(sprintf('%d site(s) checked, %d failed.', $sites->count(), $failures));

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Tenant> */
    public static function sites(mixed $only): \Illuminate\Database\Eloquent\Collection
    {
        return Tenant::query()->where('status', 'active')
            ->when(is_string($only) && $only !== '', fn ($q) => Str::isUuid($only) ? $q->whereKey($only) : $q->where('slug', $only))
            ->orderBy('created_at')->orderBy('id')->get();
    }

    /** Migration names the migrate command reported as run. @return list<string> */
    private static function ran(string $output): array
    {
        preg_match_all('/^\s*(\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+)\s.*DONE/mi', $output, $matches);

        return $matches[1];
    }
}

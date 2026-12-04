<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Runs a site's tenant migrations on the central connection with the session pointed at the site's
 * schema: the base folder (both kinds) plus the folder of its category. The caller owns the
 * transaction; PostgreSQL DDL is transactional, so a failure rolls back every step with it, and
 * the transaction-local search path is reverted by that rollback too.
 */
final class TenantMigrator
{
    public const BASE_PATH = 'database/migrations/tenant';

    public static function categoryFolder(string $siteType): string
    {
        return match ($siteType) {
            'ecommerce' => 'Ecommerce',
            'dynamic_website' => 'Dynamicwebsite',
            default => throw new RuntimeException('Invalid site category.'),
        };
    }

    /** @return list<string> */
    public static function paths(Tenant $tenant): array
    {
        return [self::BASE_PATH, self::BASE_PATH.'/'.self::categoryFolder((string) $tenant->site_type)];
    }

    /**
     * Checks that the central connection is PostgreSQL, that the tenant's schema is the one its id
     * derives and that tenancy would use the same connection as a template. Returns the schema.
     */
    public function assertSafe(Connection $central, Tenant $tenant): string
    {
        $schema = Tenant::schemaFor((string) $tenant->id);
        if ($central->getDriverName() !== 'pgsql' || $schema !== $tenant->schema_name
            || $schema !== $tenant->database()->getName()
            || $central->getName() !== $tenant->database()->getTemplateConnectionName()) {
            throw new RuntimeException('Invalid provisioning configuration.');
        }

        return $schema;
    }

    /**
     * Runs pending migrations for the tenant inside the caller's open transaction and returns the
     * migrate command's output. The search path is switched transaction-locally and restored after
     * success, so later statements in the same transaction run against the central schema again.
     */
    public function migrate(Connection $central, Tenant $tenant): string
    {
        return $this->inSchema($central, $tenant, function (Connection $central) use ($tenant): string {
            if (Artisan::call('migrate', [
                '--database' => $central->getName(),
                '--path' => self::paths($tenant),
                '--force' => true,
            ]) !== 0) {
                throw new RuntimeException('Tenant migrations failed.');
            }

            return Artisan::output();
        });
    }

    /**
     * Runs a callback with the session's search path set to the tenant schema, inside the caller's
     * transaction (e.g. to seed starter content in the same transaction as the migrations).
     */
    public function inSchema(Connection $central, Tenant $tenant, callable $callback): mixed
    {
        if ($central->transactionLevel() < 1) {
            throw new RuntimeException('Tenant schema work must run inside a transaction.');
        }
        $schema = $this->assertSafe($central, $tenant);
        $previousPath = $central->scalar('show search_path');
        $central->selectOne("select set_config('search_path', ?, true)", [$schema]);
        $result = $callback($central);
        $central->selectOne("select set_config('search_path', ?, true)", [$previousPath]);

        return $result;
    }
}

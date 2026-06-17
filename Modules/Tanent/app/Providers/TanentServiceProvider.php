<?php

namespace Modules\Tanent\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Tanent\Repositories\{TenantRepository, TenantInterface};
use Modules\Tanent\Services\{TenantService, TenantServiceInterface};
class TanentServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Tanent';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'tanent';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */

    public array $bindings = [
        TenantInterface::class => TenantRepository::class,
        TenantServiceInterface::class => TenantService::class,
    ];

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Define module schedules.
     *
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}

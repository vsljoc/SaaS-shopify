<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\SubscriptionService;
use App\Support\ProductionMailConfiguration;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('billing:expire-subscriptions', function (SubscriptionService $subscriptions): void {
    $this->info('Expired '.$subscriptions->expireDue().' subscriptions.');
})->purpose('Expire subscriptions whose billing period ended');

Schedule::command('billing:expire-subscriptions')->hourly()->withoutOverlapping();

Artisan::command('mail:check', function (): void {
    ProductionMailConfiguration::assertReady();
    $this->info('Production SMTP configuration is complete.');
})->purpose('Validate production SMTP settings without exposing credentials or sending mail');

Artisan::command('sites:upgrade-media {--dry-run}', function (): void {
    $db = DB::connection('central');
    $upgraded = 0;
    foreach (Tenant::query()->where('status', 'active')->get() as $site) {
        $schema = Tenant::schemaFor($site->id);
        if ($schema !== $site->schema_name) {
            $this->warn('Skipped '.$site->id.': schema mismatch.');
            continue;
        }
        $table = match ($site->site_type) {
            'ecommerce' => 'site_products',
            'dynamic_website' => 'site_projects',
            default => null,
        };
        if ($table === null) continue;
        $exists = $db->selectOne('select 1 as found from information_schema.tables where table_schema = ? and table_name = ?', [$schema, $table]);
        if (! $exists) {
            $this->warn('Skipped '.$site->id.': '.$table.' is missing.');
            continue;
        }
        if (! $this->option('dry-run')) {
            $db->statement('alter table "'.$schema.'"."'.$table.'" add column if not exists "image_path" varchar(255)');
        }
        $upgraded++;
    }
    $this->info(($this->option('dry-run') ? 'Ready for upgrade: ' : 'Upgraded: ').$upgraded.' active sites.');
})->purpose('Add image fields to existing active tenant schemas');

Schedule::command('orders:expire-unpaid')->everyTenMinutes()->withoutOverlapping();

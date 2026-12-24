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

Artisan::command('ai:recover-reservations', function (\App\Services\Ai\AiCredits $credits): void {
    $this->info('Released '.$credits->recover().' abandoned AI reservations.');
})->purpose('Release AI reservations older than the bounded provider request window');
Schedule::command('ai:recover-reservations')->everyMinute()->withoutOverlapping();

Artisan::command('ai:sync-plans', function (\App\Services\Ai\AiPlans $plans): void {
    DB::connection(config('tenancy.database.central_connection'))->table('workspaces')->orderBy('id')->each(fn ($w) => $plans->sync($w->id));
    $this->info('AI allowances and assistant plan limits synchronized.');
})->purpose('Grant current monthly AI allowances and suspend assistants exceeding their current plan');
Schedule::command('ai:sync-plans')->hourly()->withoutOverlapping();

Artisan::command('ai:extract-knowledge', function (\App\Services\Ai\KnowledgeService $knowledge): void {
    $db = DB::connection(config('tenancy.database.central_connection'));
    $db->table('ai_knowledge_versions')->where('status', 'extracting')->where('updated_at', '<', now()->subMinutes(5))
        ->update(['status' => 'failed', 'error' => 'Extraction was interrupted. Replace this file or paste its text to create a new draft.', 'stored_bytes' => DB::raw('length(original)'), 'updated_at' => now()]);
    foreach ($db->table('ai_knowledge_versions')->where('status', 'processing')->orderBy('created_at')->limit(10)->pluck('id') as $id) $knowledge->process($id);
    $this->info('Pending knowledge extraction checked.');
})->purpose('Recover interrupted knowledge extraction and process pending uploads');
Schedule::command('ai:extract-knowledge')->everyMinute()->withoutOverlapping();

Artisan::command('ai:expire-playground', function (): void {
    $count = DB::connection(config('tenancy.database.central_connection'))->table('ai_requests')
        ->whereIn('action', ['chat.playground', 'chat.visitor'])->where('created_at', '<=', now()->subDay())->whereNotNull('result')->update(['result' => null]);
    $this->info('Expired '.$count.' encrypted playground results; billing totals retained.');
})->purpose('Remove playground retry content after 24 hours');
Schedule::command('ai:expire-playground')->hourly()->withoutOverlapping();

Artisan::command('ai:expire-widget-sessions', function (): void {
    $db = DB::connection(config('tenancy.database.central_connection'));
    $count = $db->table('ai_widget_sessions')->where('expires_at', '<=', now())->delete();
    $this->info('Removed '.$count.' expired widget sessions.');
})->purpose('Remove expired public chatbot session tokens');
Schedule::command('ai:expire-widget-sessions')->hourly()->withoutOverlapping();

Artisan::command('calendar:video-sweep', function (\App\Services\Calendar\Video\VideoMeetings $video): void {
    // Webhooks can get lost: close rooms of meetings that are over, and settle their outcome from attendance.
    $cutoff = now()->subMinutes((int) config('livekit.late_minutes'));
    $closed = 0;
    \App\Models\Calendar\Booking::query()->whereNotNull('room_name')->whereNull('room_closed_at')
        ->where('ends_at', '<', $cutoff)->orderBy('id')->limit(200)->get()
        ->each(function ($booking) use ($video, &$closed): void {
            $video->settle($booking);
            \App\Jobs\CloseVideoRoom::dispatch($booking->id);
            $closed++;
        });
    $this->info('Closing '.$closed.' finished video rooms.');
})->purpose('Close video rooms of meetings that are over and record the outcome from attendance');
Schedule::command('calendar:video-sweep')->everyFiveMinutes()->withoutOverlapping();

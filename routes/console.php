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

Artisan::command('billing:renew-subscriptions', function (\App\Services\Billing\WalletBilling $billing): void {
    $s = $billing->renewDue();
    $this->info("Renewed {$s['renewed']}, short of money {$s['short']}.");
})->purpose('Renew plans from the owner wallet before they end');

Artisan::command('mail:reminders', function (\App\Services\Platform\DripMails $mails): void {
    $sent = $mails->run();
    $this->info($sent === [] ? 'Nobody needs a reminder.' : collect($sent)->map(fn (int $n, string $rule): string => $rule.': '.$n)->implode(', '));
})->purpose('Send the reminders for free trials, renewals and low wallets (Platform → Mail)');

// Renew first, so a plan paid from the wallet never lapses for an hour.
Schedule::command('billing:renew-subscriptions')->hourlyAt(5)->withoutOverlapping();
Schedule::command('billing:expire-subscriptions')->hourlyAt(15)->withoutOverlapping();
Schedule::command('mail:reminders')->hourlyAt(25)->withoutOverlapping();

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

Artisan::command('calendar:video-minutes', function (\App\Services\Calendar\Video\VideoMinutes $minutes): void {
    $this->info($minutes->count().' people are in video meetings.');
})->purpose('Count the minutes people spend in built-in video meetings, for the limit of their plan');
// A lock left by a killed run must not stop the counting for a day.
Schedule::command('calendar:video-minutes')->everyMinute()->withoutOverlapping(5);

Artisan::command('calendar:reminders', function (\App\Services\Calendar\Reminders $reminders): void {
    $this->info('Queued '.$reminders->sendDue().' reminder emails.');
})->purpose('Queue the booking reminder and thank-you emails that are due, each exactly once');
Schedule::command('calendar:reminders')->everyMinute()->withoutOverlapping();

Artisan::command('calendar:settle', function (\App\Services\Calendar\BookingService $bookings): void {
    // Requests nobody answered end when their time comes. Meetings nobody marked count as held a day later;
    // only recent ones, so a first run never changes a long history.
    $lapsed = $done = 0;
    \App\Models\Calendar\Booking::query()->where('status', \App\Models\Calendar\Booking::PENDING)->where('starts_at', '<=', now())->orderBy('id')->limit(200)->get()
        ->each(function ($b) use ($bookings, &$lapsed): void { $lapsed += (int) $bookings->lapse($b); });
    \App\Models\Calendar\Booking::query()->where('status', \App\Models\Calendar\Booking::CONFIRMED)->whereNull('room_name')
        ->whereBetween('ends_at', [now()->subDays(7), now()->subDay()])->orderBy('id')->limit(500)->get()
        ->each(function ($b) use ($bookings, &$done): void { $done += (int) $bookings->completeUnmarked($b); });
    $this->info('Ended '.$lapsed.' unanswered requests and completed '.$done.' meetings.');
})->purpose('End unanswered booking requests and complete meetings that took place');
Schedule::command('calendar:settle')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('calendar:sync', function (): void {
    // Read busy times from connected Google and Outlook calendars that have not been checked for 15 minutes.
    $due = \App\Models\Calendar\Connection::query()->where('status', \App\Models\Calendar\Connection::ACTIVE)->where('check_busy', true)
        ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(14)))
        ->orderBy('last_synced_at')->limit(500)->pluck('id');
    $due->each(fn ($id) => \App\Jobs\SyncCalendarBusy::dispatch($id));
    $this->info('Checking '.$due->count().' connected calendars.');
})->purpose('Refresh busy times from connected Google and Outlook calendars');
Schedule::command('calendar:sync')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('ai:prune-chats', function (\App\Services\Ai\WebChats $chats): void {
    $total = 0;
    do {
        $total += $deleted = $chats->prune();
    } while ($deleted > 0);
    $this->info('Deleted '.$total.' website chats past their retention period.');
})->purpose('Delete saved website chats whose last message is older than the retention period');
Schedule::command('ai:prune-chats')->dailyAt('03:30')->withoutOverlapping();

Artisan::command('calendar:webhooks', function (): void {
    // Webhook events whose next try is due: new ones the queue missed, and scheduled retries.
    $due = \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))->table('cal_outgoing_events')
        ->whereNull('delivered_at')->whereNull('gave_up_at')->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->limit(500)->pluck('id');
    $due->each(fn ($id) => \App\Jobs\DeliverCalendarWebhook::dispatch($id));
    $this->info('Sending '.$due->count().' webhook events.');
})->purpose('Send booking webhook events that are due, including retries');
Schedule::command('calendar:webhooks')->everyMinute()->withoutOverlapping();

Artisan::command('calendar:payment-holds', function (): void {
    // Paid bookings whose time to pay ran out: ask the provider, then confirm or free the time.
    $this->info('Handled '.app(\App\Services\Calendar\Payments\PaidBookings::class)->expireHolds().' payment holds.');
})->purpose('Confirm or release booking times held for payment');
Schedule::command('calendar:payment-holds')->everyMinute()->withoutOverlapping();

Artisan::command('inventory:sync', function (\App\Services\Inventory\ChannelSync $sync): void {
    $this->info('Queued '.$sync->queueDue().' stores and marketplaces.');
})->purpose('Look for marketplace orders and bring every connected store and marketplace in step with the shared stock');
Schedule::command('inventory:sync')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('inventory:low-stock', function (\App\Services\Inventory\LowStock $low): void {
    $this->info('Emails sent: '.$low->run());
})->purpose('Tell sellers who asked for it which products ran low or sold out since the last email');
Schedule::command('inventory:low-stock')->dailyAt('08:00')->timezone(\App\Services\Inventory\Days::ZONE)->withoutOverlapping();

Artisan::command('mcp:prune', function (\App\Services\Mcp\McpKeys $keys, \App\Services\Mcp\McpSignIn $signIn): void {
    $this->info('Deleted '.$keys->prune().' lines of what connected AI apps did and '.$signIn->prune().' ended sign-in records.');
})->purpose('Delete the activity of connected AI apps past its retention period, and ended sign-in codes and tokens');
Schedule::command('mcp:prune')->dailyAt('03:50')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\AuditLog::class)->prune())->name('audit:prune')->dailyAt('03:55')->withoutOverlapping();
Schedule::command('sites:remove-deleted')->dailyAt('04:10')->withoutOverlapping();
Schedule::command('carts:remind')->hourlyAt(25)->withoutOverlapping();
Artisan::command('sites:publish-planned', fn () => $this->info(app(\App\Services\SitePublishing::class)->due().' sites published.'))->purpose('Publish sites whose chosen time has come');
Schedule::command('sites:publish-planned')->everyMinute()->withoutOverlapping();
Artisan::command('domains:check', fn () => $this->info(app(\App\Services\SiteDomains::class)->checkAll().' addresses checked.'))->purpose('Look again at the addresses customers brought');
// By itself: name servers that do not answer must not hold up the other commands. The lock ends by itself if a run is killed.
Schedule::command('domains:check')->everyTenMinutes()->withoutOverlapping(15)->runInBackground();
Artisan::command('push:needs', fn () => $this->info(app(\App\Services\Push\NewNeeds::class)->run().' new things told.'))->purpose('Notify people of new things on their Home list');
Schedule::command('push:needs')->everyTenMinutes()->withoutOverlapping();
// Read by deploy/hosterdaddy/site-domains.sh, which makes the certificates. With --count a last line shows that the list is whole.
Artisan::command('domains:leading-here {--count}', function (): void {
    $names = app(\App\Services\SiteDomains::class)->leadingHere();
    foreach ($names as $name) {
        $this->line($name);
    }
    if ($this->option('count')) {
        $this->line('total '.count($names));
    }
})->purpose('List the proved addresses that lead to this server');
Artisan::command('domains:certificates', fn () => $this->info(app(\App\Services\SiteDomains::class)->certificates(new \SplFileObject('php://stdin')).' addresses told.'))->purpose('Take what site-domains.sh says about the certificates');
Artisan::command('ai:index-meaning', fn () => $this->info(app(\App\Services\Ai\KnowledgeMeaning::class)->index().' texts prepared.'))->purpose('Prepare published knowledge for the search by meaning');
Schedule::command('ai:index-meaning')->everyMinute()->withoutOverlapping();
// Parcels sent with the sellers' own couriers (App\Services\Shipping\ParcelWork).
Artisan::command('parcels:follow', function (\App\Services\Shipping\ParcelWork $work): void {
    $stuck = $work->sweep();
    app(\App\Services\Shipping\OwnCourier::class)->settleRest();
    $book = \App\Models\Shipping\Parcel::query()->whereIn('state', [\App\Shipping\ParcelStates::QUEUED, \App\Shipping\ParcelStates::CHECKING])->where('next_at', '<=', now())->orderBy('next_at')->limit(500)->pluck('id');
    $book->each(fn (int $id) => \App\Jobs\BookParcel::dispatch($id));
    $accounts = $work->due()->distinct()->pluck('account_id');
    $accounts->each(fn (int $id) => \App\Jobs\FollowCourier::dispatch($id));
    $this->info($book->count().' bookings and '.$accounts->count().' courier accounts to ask, '.$stuck.' interrupted.');
})->purpose('Book waiting parcels and ask the couriers for news');
Schedule::command('parcels:follow')->everyFiveMinutes()->withoutOverlapping();
Artisan::command('parcels:prune-logs', fn () => $this->info(app(\App\Services\Shipping\ParcelLog::class)->prune().' lines deleted.'))->purpose('Delete the log of parcels 90 days after their order was placed');
Schedule::command('parcels:prune-logs')->dailyAt('04:20')->withoutOverlapping();
